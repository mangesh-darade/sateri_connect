<#
Runs the Sateri agent once with Claude Code in headless mode (claude -p). Needs:
  - Claude Code installed and signed in (the `claude` command)
  - environment variables SATERI_MCP_URL (for example https://your-domain/api/v1/platform/mcp) and
    SATERI_MCP_TOKEN (a pm_ token from Platform > AI connect (MCP), Access: Read, add and update)
Usage:
  powershell -File run-agent.ps1 -Task inbox
  powershell -File run-agent.ps1 -Task daily
  powershell -File run-agent.ps1 -Task digest -Template agent_update   (the approved WhatsApp template for staff updates)
Logs go to the logs folder next to this script. The token is never written to the log.
#>
param(
    [ValidateSet('inbox', 'daily', 'digest')]
    [string] $Task = 'inbox',
    [string] $Model = 'sonnet',
    [string] $Template = ''
)

$ErrorActionPreference = 'Stop'
$here = Split-Path -Parent $MyInvocation.MyCommand.Path

if (-not $env:SATERI_MCP_URL -or -not $env:SATERI_MCP_TOKEN) {
    Write-Error 'Set SATERI_MCP_URL and SATERI_MCP_TOKEN first.'
    exit 2
}

# One run at a time: a lock file that is older than 30 minutes is ignored.
$lock = Join-Path $here ("run-$Task.lock")
if ((Test-Path $lock) -and ((Get-Item $lock).LastWriteTime -gt (Get-Date).AddMinutes(-30))) {
    Write-Output "A $Task run is still going. Skipped."
    exit 0
}
New-Item -ItemType File -Force -Path $lock | Out-Null

$logDir = Join-Path $here 'logs'
New-Item -ItemType Directory -Force -Path $logDir | Out-Null
$log = Join-Path $logDir ("$Task-" + (Get-Date -Format 'yyyyMMdd-HHmmss') + '.log')

# Temporary MCP config with the token; deleted at the end.
$cfg = Join-Path ([System.IO.Path]::GetTempPath()) ("sateri-mcp-" + [guid]::NewGuid().ToString('N') + '.json')
$json = @{ mcpServers = @{ sateri = @{ type = 'http'; url = $env:SATERI_MCP_URL; headers = @{ Authorization = "Bearer $($env:SATERI_MCP_TOKEN)" } } } } | ConvertTo-Json -Depth 6
Set-Content -Path $cfg -Value $json -Encoding utf8

$playbook = Get-Content -Raw -Path (Join-Path $here 'agent-playbook.md')
if ($Task -eq 'inbox') {
    $prompt = 'Run the inbox work from the playbook for every client in clients_list. Stop after 10 conversations in total and write the final report.'
} elseif ($Task -eq 'digest') {
    $prompt = 'Run the daily check and then send the digest to the managers of every client in clients_list, as described in the playbook, and write the final report.'
} else {
    $prompt = 'Run the daily check from the playbook for every client in clients_list and write the final report.'
}
if ($Template -ne '') {
    $prompt += " The staff update template is named $Template."
}

try {
    & claude -p $prompt `
        --mcp-config $cfg `
        --strict-mcp-config `
        --allowedTools 'mcp__sateri' `
        --permission-mode dontAsk `
        --append-system-prompt $playbook `
        --model $Model `
        --no-session-persistence `
        --output-format text 2>&1 | Tee-Object -FilePath $log
} finally {
    Remove-Item -Force -ErrorAction SilentlyContinue $cfg
    Remove-Item -Force -ErrorAction SilentlyContinue $lock
}
