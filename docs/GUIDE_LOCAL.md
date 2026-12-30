# Local Guide � Test on your PC (WAMP)

**Who this is for:** Beginners testing on a local computer  
**What you will do:** Run the app on WAMP, connect External WhatsApp, send and receive test messages  
**Time:** About 1�2 hours (first time)  
**Computer:** Windows with WAMP64  

> **Messaging provider:** This app uses **External Direct APIs only** � not Meta Graph API.  
> Primary External docs: [CHEERIO_FLOW.md](CHEERIO_FLOW.md) � [CHEERIO_CONFIGURATION.md](CHEERIO_CONFIGURATION.md) � [WEBHOOK_SETUP.md](WEBHOOK_SETUP.md)  
> API key: [https://app.cheerio.in/settings/apikey](https://app.cheerio.in/settings/apikey)

> **Tip:** Finish one step fully. Then go to the next step. Use the checklists.  
> For live customers on a real server, open the **Production** guide instead.

**Project folder:** `c:\wamp64\www\sateri_connect`  
**App link:** http://localhost/sateri_connect/public/

---

## Big picture

![8 steps from WAMP to Live Chat](images/08-roadmap.png)

| Step | Do this | You are done when |
|-----:|---------|---------------------|
| 1 | Start WAMP | Icon is green |
| 2 | Install app and login | Dashboard opens |
| 3 | Make a External WhatsApp app | https://app.cheerio.in |
| 4 | Copy token and IDs | You wrote 5 values in Notepad |
| 5 | Paste into Settings | Save works |
| 6 | Tunnel + webhook | External / WABA webhook verified |
| 7 | Sync templates | You see `hello_world` |
| 8 | Send and chat | Phone and Live Chat both work |

---

## What you need

| Item | Why |
|------|-----|
| WAMP64 | Runs the website (Apache + MySQL + PHP) |
| This project in `c:\wamp64\www\sateri_connect` | The app files |
| External account | To use External live WhatsApp |
| Your phone number | For test messages (OTP) |
| Internet | To talk to External |
| PowerShell or CMD | To run commands |

**You do not need:** paid hosting, Twilio, or a paid ngrok plan.  
We use a free Cloudflare tunnel for local testing.

---

# PART A � Run the app on your PC

## Step 1 � Start WAMP

1. Open **WAMP** from the Start Menu.  
2. Wait until the icon is **green**.  
3. Make sure **Apache** and **MySQL** (or MariaDB) are running.

![WAMP green and local URL](images/01-wamp-and-url.png)

### Checklist

- [ ] WAMP icon is green  
- [ ] http://localhost/ opens in the browser  

### If the icon is orange or red

- Left-click WAMP ? **Apache ? Service ? Start**  
- Left-click WAMP ? **MySQL ? Service ? Start**  
- If port 80 is busy, stop Skype or IIS, then try again.

---

## Step 2 � Check the project folder

Your folder should look like this:

```
c:\wamp64\www\sateri_connect\
  app\
  public\          ? open this from the browser
  writable\
  vendor\
  spark
  .env
  composer.json
```

Open this link:

```
http://localhost/sateri_connect/public/
```

- If you see **Install** ? go to Step 3.  
- If you see **Login** ? go to Step 4.

---

## Step 3 � Install the app (first time only)

Open:

```
http://localhost/sateri_connect/public/install
```

Follow each screen:

| Screen | What to enter |
|--------|----------------|
| Requirements | All items should be green |
| Database | Host `localhost`, user `root`, password empty (often), database name `sateri_connect` |
| App | Base URL: `http://localhost/sateri_connect/public/` |
| Admin | Your name, email, password � **save these** |
| External | You can skip this and fill Settings later |
| Finish | Click Finish |

### Make the database in phpMyAdmin (if needed)

1. Open WAMP ? **phpMyAdmin**  
2. New database ? name `sateri_connect` ? Create  

### Checklist

- [ ] Install finished with no red errors  
- [ ] `/install` no longer asks you to install again  

---

## Step 4 � Login

Open:

```
http://localhost/sateri_connect/public/login
```

![Login page](images/02-login.png)

1. Enter your admin email and password.  
2. Click **Login**.  
3. You should see the **Dashboard**.

### Example (only if you used this in local setup)

| Field | Example |
|-------|---------|
| Email | `admin@sateri_connect.local` |
| Password | The password you chose |

Change the password later. Do not share it.

### Checklist

- [ ] Dashboard opens  
- [ ] Left menu shows **Inbox, Data, Marketing, Automation, Analytics, System**  
- [ ] **Settings** is not in the left menu. Open it from the profile menu. **Email Settings** is under **Email Manager**  

---

## Step 5 � Fix PHP SSL on Windows (important)

Without this, External calls fail with an SSL error.

### 5.1 Download the certificate file

1. Download: https://curl.se/ca/cacert.pem  
2. Save it here (change the PHP version if yours is different):

```
C:\wamp64\bin\php\php8.4.15\cacert.pem
```

### 5.2 Edit `php.ini`

Open:

```
C:\wamp64\bin\php\php8.4.15\php.ini
```

Set these lines:

```ini
curl.cainfo = "C:\wamp64\bin\php\php8.4.15\cacert.pem"
openssl.cafile = "C:\wamp64\bin\php\php8.4.15\cacert.pem"
```

### 5.3 If terminal `php` is a different PHP

Run `where php`.  
If it shows another folder, set the same two lines in **that** `php.ini` too.

### 5.4 Restart WAMP

WAMP tray ? **Restart All Services**.

### Checklist

- [ ] `cacert.pem` is saved  
- [ ] Both lines are in `php.ini`  
- [ ] WAMP was restarted  

---

# PART B � External setup

## Step 6 � External account + API key

1. Open https://app.cheerio.in/  
2. Log in.  
3. Open **My Apps** ? your app (or create a new app).  
4. Add **WhatsApp**. Open **API Setup** / **Try it out**.

### Checklist

- [ ] You can open WhatsApp API Setup  
- [ ] You can see \(External live number\) and Access token  

---

## Step 7 � Copy these values

![External WhatsApp API Setup](images/03-meta-api-setup.png)

Copy from External and keep them in Notepad:

| # | From External | Paste into this app |
|---|-----------|---------------------|
| 1 | Temporary access token | Access Token |
| 2 | \(External live number\) | \(External live number\) |
| 3 | WhatsApp Business Account ID | WhatsApp Business Account ID |
| 4 | App settings ? Basic ? Webhook Secret | Webhook Secret (signature) |
| 5 | Make your own secret string | Webhook Verify Token |

### Make a verify token (example)

```
my_local_verify_token_9f3a2c
```

Use the **same** string later in External webhook settings.

### API version

```
v26.0
```

### Important

- Temporary tokens expire. Make a new one if send fails later.  
- Never share your token or Webhook Secret.  
- You do **not** need App ID in this app's Settings screen.

### Add your phone for testing

1. In API Setup, add your phone as a test number.  
2. Enter the OTP.  
3. Only verified phones get sandbox messages.

### Checklist

- [ ] Token copied  
- [ ] \(External live number\) copied  
- [ ] WABA \(in External\) copied  
- [ ] Webhook Secret copied  
- [ ] Verify token written down  
- [ ] Your phone is verified in External  

---

# PART C � Save settings in the app

## Step 8 � Settings ? External API

1. Open **Settings** from the profile menu. It is not in the left sidebar.  
2. Open the **External API** tab.

![Settings External API](images/04-settings-meta.png)

3. Paste all values.  
4. Set API Version to `v26.0`.  
5. Click **Save Settings**.

If a field shows dots (`����`), leave it empty to keep the old value.  
To change it, paste a new value and Save.

### Checklist

- [ ] Save worked  
- [ ] You did not leave fake / test IDs  

---

## Step 9 � Sync templates (test the connection)

Open PowerShell:

```powershell
cd c:\wamp64\www\sateri_connect
php spark templates:sync
```

Good result:

```text
Syncing templates from External Direct API...
Synced 5 template(s).
```

- SSL error ? go back to Step 5.  
- Auth error ? get a new API key in External, Save again, sync again.

Then open:

```
http://localhost/sateri_connect/public/templates
```

![Templates after sync](images/07-templates-sync.png)

You should see **`hello_world`** with status **APPROVED**.

### Checklist

- [ ] Sync command worked  
- [ ] `hello_world` is in Templates  

---

# PART D � Webhooks (so replies show in Live Chat)

External cannot reach `localhost`. You need a public HTTPS link (tunnel).

## Step 10 � Start Cloudflare tunnel

### Install once

```powershell
winget install --id Cloudflare.cloudflared -e --accept-package-agreements
```

### Run every time you test incoming messages

```powershell
cloudflared tunnel --url http://localhost:80
```

Keep this window open.

![Cloudflare tunnel](images/05-cloudflare-tunnel.png)

You will see a link like:

```text
https://something.trycloudflare.com
```

### Your webhook URL

```text
https://something.trycloudflare.com/sateri_connect/public/webhooks
```

If you restart the tunnel, the link changes. Update External webhook URL again.

### Optional: ngrok

```powershell
winget install --id Ngrok.Ngrok -e
ngrok config add-authtoken YOUR_TOKEN
ngrok http 80
```

Then use:

```text
https://YOUR-ID.ngrok-free.app/sateri_connect/public/webhooks
```

### Checklist

- [ ] Tunnel is running  
- [ ] You copied the full `/webhooks` URL  

---

## Step 11 � Set webhook in External / WABA

1. External Dashboard / WABA webhook settings.  
2. Edit:
   - **Callback URL** = URL from Step 10  
   - **Verify token** = same as Settings ? Webhook Verify Token  
3. Save. Provider should say it is verified.  
4. Subscribe to **`messages`**.

### Quick local test (optional)

```powershell
curl "http://localhost/sateri_connect/public/webhooks?hub.mode=subscribe&hub.verify_token=YOUR_TOKEN&hub.challenge=12345"
```

You should see `12345`.

### Checklist

- [ ] Webhook verified in External  
- [ ] `messages` is subscribed  
- [ ] Tunnel is still open  

---

# PART E � Send and receive messages

## Step 12 � Add a contact

1. Open **Contacts** ? Add.  
2. Enter name.  
3. Enter mobile with country code, digits only (no `+` or spaces).

Example (India):

```text
9198xxxxxxxx
```

4. Save. Status = active.

### Checklist

- [ ] Contact saved  
- [ ] Number matches your External test phone  

---

## Step 13 � Send the first template (`hello_world`)

The first message to a user must be a **template**.

Ways to send:

1. **Live Chat** ? Template button ? `hello_world` ? Send  
2. Or make a small **Campaign** with `hello_world`  
3. Then run:

```powershell
cd c:\wamp64\www\sateri_connect
php spark queue:process
```

Your phone should get the Hello World message.

### Checklist

- [ ] Message arrived on your phone  

---

## Step 14 � Reply from phone ? see Live Chat

1. On your phone, reply (example: `hii`).  
2. Keep the tunnel open.  
3. Open:

```
http://localhost/sateri_connect/public/chat
```

4. Click the chat on the left.  
5. You should see the incoming message.

![Live Chat](images/06-live-chat.png)

### Checklist

- [ ] Chat shows in the left list  
- [ ] Click opens the chat  
- [ ] You see the reply text  

---

## Step 15 � Reply from Live Chat

After the customer messages you, you have about **24 hours** to send free text.

1. Type `hello`.  
2. Click the green Send button.  
3. The message should show in the chat and on the phone.

### If send fails

| Message | What to do |
|---------|------------|
| Outside the 24-hour window | Send a template first, or wait for a customer reply |
| Token / login error | New token ? Settings ? Save |
| SSL error | Step 5 again |
| Failed to parse JSON | Press Ctrl+F5 and try again |

### Checklist

- [ ] Outbound message reached the phone  
- [ ] No red error  

---

# PART F � Queue workers

Some messages wait in **Queue** until a worker runs.

```powershell
cd c:\wamp64\www\sateri_connect
php spark queue:process
php spark campaigns:process
php spark automations:process
```

`automations:process` also runs:
- **Delay resume** jobs (workflow Delay nodes)
- **Sequence** due steps (multi-step drips)

For daily use, run these every minute (Windows Task Scheduler).  
See [CRON_SETUP.md](CRON_SETUP.md).

### After pulling new code

```powershell
cd c:\wamp64\www\sateri_connect
php spark migrate
php spark db:seed PermissionSeeder
```

### Checklist

- [ ] You can run `queue:process`  
- [ ] You can run `automations:process`  
- [ ] Test messages do not stay pending forever  

---

# PART G � Team Inbox 2.0

**URL:** `/chat`  
**Permission:** `chat.view` (status change needs `chat.close`)

### Statuses

| Status | Meaning |
|--------|---------|
| open | Active conversation |
| pending | Waiting on customer / follow-up |
| intervened | Agent took over from bot |
| chatbot | Handled by automation / bot |
| resolved | Done (legacy `closed` maps here) |

### Filters

Left sidebar scopes include Active, Expired window, CTWA, FRT exceeded, Resolved, and status chips.

### Agent actions

1. Open a conversation.  
2. Use the **status** dropdown (Open / Pending / Intervened / Chatbot / Resolved).  
3. Or click **Resolve** / **Reopen**.  
4. Assign agent (if you have `chat.assign`).  

Dummy inbox samples (local only):

```powershell
php spark db:seed ConversationSeeder
```

Mobiles use `91999900xxxx`.

### Checklist

- [ ] Filters change the conversation list  
- [ ] Resolve / status dropdown updates the chat header  
- [ ] Reopen brings a resolved chat back to Open  

---

# PART H � Workflows (visual builder)

**URL:** `/automations` ? **Builder** (fullscreen canvas)  
**Permission:** `automations.edit`

### Useful nodes

| Node | What it does |
|------|----------------|
| Incoming WhatsApp | Trigger on inbound message |
| Campaign Sent | Fires when a WhatsApp campaign starts (per contact) |
| Delay | Pauses the flow; resumes via `automations:process` |
| Send email / Assign bot / Update chat status | New actions |
| Attribute condition | Branch on contact field |

### How to test Delay

1. Build: Trigger ? Delay (1�5 sec) ? Update chat status / Add note.  
2. Save + set **Active**.  
3. Trigger the flow (send a matching WhatsApp message).  
4. Run: `php spark automations:process`  
5. Confirm the next node ran (status / note), not a restart from the first node.

Catalog of sample flows: **System ? Setup Workspace ? Automations guide** (`/guide/automations`).

### Checklist

- [ ] Builder opens fullscreen (no sidebar)  
- [ ] Save shows a toast (not hidden behind the canvas)  
- [ ] Delay resumes the **next** node after `automations:process`  

---

# PART I � Sequences (multi-step drips)

**URL:** `/sequences`  
**Permissions:** `sequences.view` / `create` / `edit` / `delete`

1. Create a sequence (name, Active, Exit on reply).  
2. Add steps: delay (minutes) + text or template.  
3. Enroll a contact by **contact ID** on the edit form.  
4. Run `php spark automations:process` so due steps send.  
5. If the contact replies and Exit on reply is on, enrollment stops.

Agents typically have **view only**; managers/admins can edit.

### Checklist

- [ ] Sequence appears in the list  
- [ ] Enroll succeeds for an active sequence  
- [ ] Inactive sequence blocks enroll  
- [ ] Reply exits the enrollment  

---

# PART J � Menu meaning (short)

Nav groups (left sidebar):

| Group | Items |
|-------|--------|
| Inbox | Dashboard, Team Inbox |
| Data | Contacts (All Contacts, Customer Groups, Attributes, Smart Forms) |
| Marketing | Broadcasts, Email Manager, Template Library |
| Automation | Workflows, Sequences, Keywords, Queue |
| Analytics | Analytics |
| System | Users, Roles, Setup Workspace |

**Email Manager** opens: Email Manager, Email Templates, Email Workflows (Auto Drips), Email Settings.  
**Setup Workspace** opens: Local Guide, Production Guide, Meta Publish Guide, Meta Screenshot Guide, Automations Guide.

Settings is not a sidebar item. WhatsApp **Connect WhatsApp** is not on the client screen. The platform admin connects each number from **Platform ? Embedded Signup**.

| Menu | Use |
|------|-----|
| Team Inbox | 1:1 chat + statuses / filters |
| Email Manager | Campaigns, templates, drips, and Email Settings |
| Sequences | Multi-step drips |
| Workflows | Visual automations |
| Keyword Bot | Auto replies |
| Setup Workspace | Local / Production / Meta / Automations guides (`guide.view`) |
| Roles | Permission matrix (includes `sequences.*`, `guide.view`) |

More detail: [USER_GUIDE.md](USER_GUIDE.md)

---

# PART K � WhatsApp / External rules (simple)

1. First message to a new user ? **template only**.  
2. After they reply ? free text for about **24 hours**.  
3. In test mode ? only **verified test phones** work.  
4. Webhooks need a **public HTTPS** URL (tunnel).  
5. Temporary tokens **expire** � make a new one when needed.  
6. Full production needs business verification later � not needed for this first test.

More: [CHEERIO_FLOW.md](CHEERIO_FLOW.md)

---

# PART L � Verify with automated tests

Use PHP **8.2** from WAMP if your default `php` has broken extensions:

```powershell
cd c:\wamp64\www\sateri_connect
C:\wamp64\bin\php\php8.2.29\php.exe spark migrate
C:\wamp64\bin\php\php8.2.29\php.exe spark db:seed PermissionSeeder
C:\wamp64\bin\php\php8.2.29\php.exe spark functional:smoke
```

Expect: smoke + permissions + inbox + workflow all **pass**.

Individual suites:

```powershell
php spark inbox:test
php spark workflow:test
php spark permissions:audit
```

---

# Problems and fixes

| Problem | Fix |
|---------|-----|
| Page not found | Use `/sateri_connect/public/...` in the URL |
| Install keeps opening | Finish install; app must be marked installed |
| Sync SSL error | Step 5 + restart WAMP |
| Sync auth error | New token ? Save ? sync again |
| Webhook verify fails | Same verify token in app and External |
| No inbound chat | Tunnel closed, wrong URL, or `messages` not subscribed |
| Chat click issues | Ctrl+F5, click the conversation again |
| Sequence / Delay SQL error | Run `php spark migrate` |
| Missing Sequences menu | Seed permissions; role needs `sequences.view` |
| Builder Save toast missing | Hard-refresh builder CSS (`automations-flow.css?v=5`) |
| Delay restarts whole flow | Update code (resume uses real rule id); re-test with `workflow:test` |

Logs folder:

```
c:\wamp64\www\sateri_connect\writable\logs\
```

---

# Final checklist

- [ ] WAMP is green  
- [ ] Login works  
- [ ] SSL fix done + WAMP restarted  
- [ ] External WhatsApp app ready  
- [ ] Test phone verified  
- [ ] Settings External values saved  
- [ ] `php spark templates:sync` works  
- [ ] `hello_world` is in Templates  
- [ ] Tunnel running  
- [ ] External webhook OK + `messages`  
- [ ] Contact added  
- [ ] Template received on phone  
- [ ] Phone reply shows in Live Chat  
- [ ] You can reply from Live Chat  
- [ ] Team Inbox status / filters work  
- [ ] Sequence create + enroll works  
- [ ] Workflow Delay resumes correctly  
- [ ] You know `queue:process` + `automations:process`  
- [ ] `functional:smoke` passes  

When all boxes are checked, your first WhatsApp setup is working.

# PART M - Menu-wise screen guide (client workspace)

Every screen in the left menu, one by one: what it is for, what you must set up first, every button, step-by-step tasks, rules and fixes. Order follows the sidebar: Dashboard, Team Inbox, Contacts, Broadcasts, Email, Templates, Automation, Social, Ads, Reports, Users, Wallet, Settings.

> **Tip**
> Read the blue **Pre-requisites** box at the top of each screen first. If a prerequisite is missing, the screen will show an error or stay empty.
> Items marked "not verified" were read from code only and not run in a browser.

## Core > Dashboard
> **Pre-requisites**
> - Permission `dashboard.view` to open the page.
> - Permission `emails.view` to see the Email card and the Email line in the chart. Without it, only the WhatsApp card shows.
> - Permission `campaigns.create` to see the New campaign buttons.
> - Permission `reports.view`, `settings.view` or `users.view` to see the All button on Recent activity.
> - WhatsApp messages, email logs and campaigns must exist for numbers and charts to show something.
> - No cron job is needed. All numbers are live queries on each page load.

**Where:** `/dashboard` | **Permission:** `dashboard.view` | **Controller:** `Dashboard::index`

The Dashboard is the home page after login. It shows the main counts, WhatsApp and Email results for today and this month, a 14-day chart, campaign status, recent campaigns and recent activity. The page only reads data. It does not change anything.

### What you see on the screen
- **KPI row (4 cards, all clickable):**
  - Contacts: number of contacts that are not deleted. Links to `/contacts`.
  - Campaigns: total campaigns in WhatsApp and Email. Links to `/campaigns`.
  - Open chats: conversations with status open. Links to `/chat`.
  - Queue pending: outgoing message queue rows with status pending. Links to `/queue`.
- **WhatsApp card:**
  - Header: Today (messages sent today) and Month (sent this month to date). Report button.
  - Sent: all-time outbound messages with status sent, delivered or read.
  - Delivered: outbound messages with status delivered or read. Hint shows the percent of Sent.
  - Read: outbound messages with status read. Hint shows the percent of Sent.
  - Replies: all-time inbound messages. Hint "Inbound".
  - Failed: outbound messages with status failed. Turns red with hint "Needs attention" when above 0. Otherwise hint "All good".
- **Email card (only with `emails.view`):**
  - Header: Today and Month, based on sent emails. Report button.
  - Sent: all-time email log rows with status sent.
  - Opened: email log rows with at least one open. Hint shows the percent of Sent.
  - Clicked: email log rows with at least one click. Hint shows the percent of Sent.
  - Bounced: bounce events. Turns red when above 0. Hint "Auto-suppressed".
  - Failed: email log rows with status failed. Turns red with hint "Needs attention" when above 0.
- **Sent by channel - 14 days (line chart):**
  - WhatsApp line: sent per day.
  - Email line: sent per day. Only with `emails.view`.
  - Replies line (dotted): inbound WhatsApp messages per day.
  - Failed line: WhatsApp failed plus Email failed per day.
  - Days run oldest first, labels like "Jan 5". Clicking a legend item hides or shows that line (Chart.js default).
- **Campaigns by status (doughnut chart):** one slice per campaign status found in both campaign tables. Shows "No campaigns yet" with a New campaign button when there are no campaigns.
- **Recent campaigns (table, 8 rows):** newest campaigns from WhatsApp and Email. Columns: Name (channel icon and link), Status (status badge), Sent (count, right aligned). Header buttons New and All. Empty state shows Create campaign.
- **Recent activity (table, 8 rows):** latest activity log rows. Columns: Time, User (or "System"), Action (badge), Details. Empty state: "No recent activity yet".

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| KPI card Contacts | Opens the contacts list | `/contacts` (no check on the card; the target page checks its own permission) |
| KPI card Campaigns | Opens the campaigns list | `/campaigns` (no check on the card) |
| KPI card Open chats | Opens the live inbox | `/chat` (no check on the card) |
| KPI card Queue pending | Opens the queue | `/queue` (no check on the card) |
| WhatsApp Report | Opens WhatsApp analytics | `/analytics?tab=whatsapp` (no check on the card) |
| Email Report | Opens email analytics | `/email-manager?tab=analytics` (card needs `emails.view`) |
| Recent campaigns: New | Creates a campaign | `/campaigns/create`, `campaigns.create` |
| Recent campaigns: All | Opens the campaigns list | `/campaigns` (no check on the button) |
| Recent campaigns: Create campaign (empty state) | Creates a campaign | `/campaigns/create`, `campaigns.create` |
| Campaigns chart: New campaign (empty state) | Creates a campaign | `/campaigns/create`, `campaigns.create` |
| Campaign name link | Opens the campaign. WhatsApp: `/campaigns/{id}`. Email: `/campaigns/email/{id}` | No check on the link |
| Recent activity: All | Opens the activity log | `/activity-logs`, `reports.view` or `settings.view` or `users.view` |
| Chart legend item | Hides or shows one chart line | Client only, no route |

There is no refresh button and no auto refresh. The page loads once.

### Step by step
**Task: Check today's WhatsApp and Email results**
1. Open `/dashboard` from the menu.
2. Read the Today and Month values in the WhatsApp card header.
3. Read the metrics below. Red values need attention.
4. For the full report, click Report in the card header.

**Task: Check the last 14 days**
1. Look at the line chart "Sent by channel - 14 days".
2. Click a legend item to hide a line. Click it again to show it.
3. Hover over a point to see the value for that day.

**Task: Find a recent campaign**
1. Look at the Recent campaigns table.
2. Click the campaign name to open it.
3. Click All to see every campaign.

**Task: Update the numbers**
1. Reload the browser page. There is no other refresh.

### Rules and limits
- The page is read only. It writes no data and no activity log rows.
- Each load runs the queries again (DashboardStats). Numbers are not cached on this page.
- Before the queries, the page runs `PerformanceIndexes::ensure()` on the database connection. What it creates was not verified.
- Today means the current day in the app timezone (`app_day_bounds_utc`). Month means month to date (`AppDateTime::monthToDateBoundsUtc`).
- WhatsApp Sent = outbound with status sent, delivered or read. Delivered = delivered or read. Read = read only. Failed = outbound failed. Replies = inbound.
- Percent hints = part divided by Sent, times 100, one decimal. Blank when Sent is 0.
- Email Opened and Clicked count email log rows with open_count or click_count above 0. Bounced counts rows of type bounce in the recipient events table.
- Chart Failed line = WhatsApp failed plus Email failed for that day.
- If an email query fails, Email numbers show 0 and the error is written to the application log only.
- Recent campaigns: last 8 rows from both campaign tables, sorted by created date, newest first.
- Recent activity: last 8 rows.
  - Admin roles (see `ActivityLogModel::ADMIN_ROLE_SLUGS`) and users with the wildcard permission see all users' rows.
  - Other users see only their own rows.
  - Platform admin rows and impersonate actions are hidden for everyone.
- Campaign chart labels are the status values found in the database. Colors are fixed in `dashboard.js` for the first 7 slices.
- If Chart.js is not loaded, the charts stay blank. `dashboard.js` returns early.
- The controller also returns JSON (`?format=json` or AJAX). The page's JavaScript does not use it.

### If something goes wrong
- Numbers look old: reload the page. There is no auto refresh.
- Email card is missing: the user does not have `emails.view`. Ask an admin to give the permission.
- Email numbers show 0 but emails were sent: an email query failed. Check the application log for "DashboardStats::email failed" or "DashboardStats::emailBuckets failed".
- Campaign chart shows "No campaigns yet": no campaigns exist in either channel.
- Charts are empty and no lines show: Chart.js is not loaded on the page, or there is no data in the last 14 days.
- Recent activity shows "No recent activity yet": no logs yet, or a non-admin user has no own actions.
- Access denied on open: the user lacks `dashboard.view`. Ask an admin to add the permission to the role.



## Inbox > Team Inbox
> **Pre-requisites**
> - Permission `chat.view` to open the screen. `chat.send` to reply, edit, use templates, AI Summary, payment links and contact attribute or group changes. `chat.assign` for the Assign dropdown. `chat.close` for the Status dropdown and Resolve or Reopen.
> - WhatsApp provider set up in Settings (Meta Cloud API or External). Without it, WhatsApp sends fail.
> - Webhooks set up in Settings > Webhooks (verify token and an https public URL). Otherwise inbound messages do not arrive and a yellow banner shows at the top.
> - For Instagram or Messenger: Page ID and Page Access Token in Settings, and the Instagram or Messenger inbox switched on in Settings. Otherwise the menu item shows "Setup in Settings".
> - Approved templates synced (Templates > Sync, needs `templates.sync`). The Template picker only lists templates with status APPROVED.
> - AI features: AI enabled and an API key in Settings > AI. AI Suggest is shown only when AI is enabled; the AI endpoints need the API key too (AI Summary shows an error without it).
> - Online payments: Razorpay key ID and secret in Settings > Payments. Without them the payment link button is hidden.
> - Cron `inbox:sla-check` (every 5 minutes) for first-response overdue alerts. Cron `payments:reconcile` (every 10 minutes) to mark paid payment links.

**Where:** `/chat` (channel set by `?channel=whatsapp`, `messenger`, `instagram`; `all` is accepted by the server) | **Permission:** `chat.view` | **Controller:** `Chat::index` (page), `Chat::conversations`, `Chat::messages`, `Chat::send`, `Chat::edit`, `Chat::markRead`, `Chat::addNote`, `Chat::assign`, `Chat::setStatus`, `Chat::search`, `Chat::aiSuggest`, `Chat::aiSummary`, `Chat::quickReplies`, `PaymentLinks::create`

The Team Inbox is the shared chat screen for WhatsApp, Messenger and Instagram. Agents see the conversation list on the left, open a chat, read the messages, reply, add internal notes, assign the chat, and set its status. The sidebar entry is **Inbox > Team Inbox**, with children **WhatsApp**, **Messenger** and **Instagram**. There is also an **Inbox > Quick Replies** entry (`/quick-replies`, permission `chat.view`), which is a separate screen.

### What you see on the screen
- **Webhook banner** (yellow, top): shown when the public webhook URL is not https or the verify token is empty. Link: Settings > Webhooks.
- **Sidebar header**: channel name and subtitle (WhatsApp shows the business phone setting, the others show "Instagram Messaging" or "Facebook Messenger").
- **Add contact icon** (+): link to `/contacts/create`.
- **Filters icon**: opens the Filters panel.
- **Old chats first icon**: flips the sort order of the list (oldest last message first).
- **Menu icon (three dots)**: Export Report, Export Form Messages, Export / backup chats (only if `contacts.export`), Import / restore chats (only if `contacts.import`), Read help article (`/guide/local`).
- **Search box**: placeholder "Search by name or phone". Also matches the channel id for Instagram and Messenger. The "Name/Phone" label next to it is fixed text, not a selector.
- **Scope button** ("All Chats (n)"): dropdown with All Chats, Open, Pending, Chatbot, Intervened, Resolved, Active (24h), Expired, Unassigned, Assigned to Agents, FRT Exceeded, CTWA, Unread. The count shows how many chats are in the list.
- **Chats to show** dropdown: 50, 100, 500, 1000, All. Saved in the browser (localStorage key `chat_limit`).
- **Unread toggle**: shows "Unread n" (sum of unread counts in the list) and filters to unread chats.
- **Status chips**: Open, Pending, Bot (stored status `chatbot`), Resolved, All (default on load).
- **Conversation list items**: avatar with channel badge, name or phone, time of last message, last message preview, status badge, unread count. Flags: New (unread), CTWA (came from a click-to-WhatsApp ad), FRT (first response time exceeded), Expired (24h window closed), Unassigned, My Chat (assigned to you). The open chat is highlighted.
- **Empty list**: "No conversations". Load error: "Failed to load conversations".
- **Thread header**: avatar, contact name, phone or channel id, then the buttons listed below.
- **Notes panel** (opened with the sticky-note icon): internal notes for the contact, newest at the bottom, and an input "Add internal note..." with an Add button.
- **Message timeline**: the latest 50 messages of the contact, with a day separator. Each bubble shows the time and, for outgoing messages, a delivery tick: clock (queued or pending), single tick (sent), double tick (delivered), blue double tick (read), red exclamation (failed). Media shows as image, video, audio player or an "Attachment" link. Edited messages show "Edited". Unsupported types show a note.
- **Edit bar** (only while editing): "Edit message" or "Send again", a hint, and Cancel.
- **Banner "Outside the 24-hour window"** (WhatsApp): the composer is locked and the message says to send an approved template first.
- **Banner "Outside the 24-hour messaging window for this channel"** (Messenger or Instagram).
- **Composer** (only with `chat.send`; without it the text "You do not have permission to send messages." shows): Emoji, Attach, Quick replies (bolt), Payment link (only if Razorpay is set up), AI Suggest (only if AI is enabled), text box "Type a message", Send button.
- **Send template call-to-action** (shown when the 24h window is closed on WhatsApp): text "24h session closed" and a "Send template" button.
- **AI suggestions shelf**: three suggestion buttons with a close (x).
- **Filters panel** (left offcanvas from the filter icon): General status select, Unread select, Assignee select, Group select, Attribute key, operator and value, "Show old chats first" checkbox, Apply filters button.
- **Send Template modal**: Template select, header media upload (only if the template header is image, video or document), variable fields, Cancel and Send.
- **AI Conversation Summary modal**: text, Copy and Close.
- **Payment link modal** (only if Razorpay is set up): amount (INR), "For" description, Create link button.
- **Contact side panel**: see the next section, "Team Inbox > Contact side panel".
- **Export and import modals**: see the section "Team Inbox > Inbox transfer (export and import)".

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Add contact (+) | Opens the contact create page. | Link to `/contacts/create`. Permission of that page (not verified here). |
| Filters icon | Opens the Filters panel and loads its values from the current filter. | Client only. |
| Old chats first icon | Sorts the list oldest first or newest first and reloads the list. | GET `/chat/conversations`, `chat.view`. |
| Menu > Export Report | Downloads a CSV of the rows already loaded in the list: Name, Phone, Status, Unread, Last message, Last activity. | Client only (no server call). |
| Menu > Export Form Messages | Downloads a CSV of the loaded list: Name, Phone, Preview. | Client only. |
| Menu > Export / backup chats... | Opens the export modal. Shown only if `contacts.export`. | Modal, see transfer section. |
| Menu > Import / restore chats... | Opens the import modal. Shown only if `contacts.import`. | Modal, see transfer section. |
| Menu > Read help article | Opens the help page. | Link to `/guide/local`. |
| Search box | Reloads the list with the text (name, phone or channel id), 300 ms after typing stops. No minimum length. | GET `/chat/conversations?q=`, `chat.view`. |
| Scope button and dropdown | Filters the list. Options map to status (Open, Pending, Chatbot, Intervened, Resolved), composite filters (Active, Expired, Unassigned, Assigned, FRT Exceeded, CTWA, Unread) and All Chats. | GET `/chat/conversations`, `chat.view`. |
| Chats to show | Sets how many chats the list loads (50, 100, 500, 1000, All). Server caps numbers at 1000; "All" loads every chat. | GET `/chat/conversations?limit=`, `chat.view`. |
| Unread toggle | Shows unread chats only. | GET `/chat/conversations?unread_only=1`, `chat.view`. |
| Status chips (Open, Pending, Bot, Resolved, All) | Filters the list by stored status. Bot is status `chatbot`. | GET `/chat/conversations?status=`, `chat.view`. |
| Conversation list item | Opens the chat: loads messages, marks the chat read, and opens notes closed. On phones it switches to the thread view. | GET `/chat/messages/{contact_id}`, `chat.view`. |
| Back arrow (phones) | Returns to the list. | Client only. |
| Filters > Apply filters | Applies status, unread, assignee, group, attribute and "old chats first" to the list. | GET `/chat/conversations`, `chat.view`. |
| Contact icon (id card) | Opens the contact side panel. | GET `/chat/contact/{contact_id}`, `chat.view`. |
| Notes icon (sticky note) | Shows or hides the notes panel. | Client only. |
| Assign select (Unassigned or an active agent) | Assigns the contact and its chat to the chosen agent. "Unassigned" clears it. Only active users are listed. | POST `/chat/assign`, `chat.assign`. Shown only with `chat.assign`. |
| Status select (Open, Pending, Intervened, Chatbot, Resolved) | Sets the chat status. | POST `/chat/status`, `chat.close`. Shown only with `chat.close`. |
| Resolve (check) | Sets status Resolved. For WhatsApp it may also send the CSAT question. | POST `/chat/status`, `chat.close`. |
| Reopen (folder, hidden until the chat is resolved) | Sets status Open. | POST `/chat/status`, `chat.close`. |
| AI Summary (magic icon, label "AI Summary") | Creates an AI summary of the last 20 messages and shows it in a modal. Copy copies the text. | POST `/chat/ai-summary`, `chat.view` (button shown with `chat.send`). |
| Template (file icon, label "Template") | Opens the Send Template modal. WhatsApp only. | Client, then POST `/chat/send`, `chat.send`. |
| Notes Add / Enter in notes input | Saves an internal note for the contact. Notes are not sent to the customer. | POST `/chat/note`, `chat.view`. |
| Message edit (pen, on your own text messages) | Puts the text in the composer in edit mode (see Rules). | Client, then POST `/chat/messages/{id}/edit`, `chat.send`. |
| Edit bar Cancel | Leaves edit mode and clears the composer. | Client only. |
| Emoji (smile) | Opens the emoji picker. Only when the 24h window is open. | Client only. |
| Emoji button in the picker | Inserts the emoji at the cursor. | Client only. |
| Attach (paperclip) | Opens the file picker. Blocked with the message "Outside 24h window, use Template" when the window is closed. Accepted types: image, PDF, video, audio. | Client, then POST `/chat/send` with the file, `chat.send`. |
| Quick replies (bolt) or typing "/" | Opens the quick reply menu. Typing "/" alone starts the search by shortcut. | GET `/chat/quick-replies?contact_id=`, `chat.view`. |
| Quick reply item | Puts the reply text in the composer. If the composer only holds "/query", it is replaced. Otherwise the reply is added after the existing text. Nothing is sent. | Client only. |
| Payment link (rupee icon, only if Razorpay is set up) | Opens the payment link modal. | Client. |
| Create link (payment modal) | Creates a Razorpay payment link and adds its text to the composer. Nothing is sent until you press Send. | POST `/chat/payment-link` (`PaymentLinks::create`), `chat.send`. |
| AI Suggest (magic icon, only if AI is enabled) | Asks the AI for three short reply options. Uses the composer text, or the last customer message if the composer is empty. | POST `/chat/ai-suggest`, `chat.view`. |
| AI suggestion pill | Puts the suggestion in the composer (not sent). | Client only. |
| Close (x) on suggestions | Hides the suggestions. | Client only. |
| Send (paper plane) or Enter | Sends the text, the file, or saves the edit. Shift+Enter adds a new line. Enter picks a quick reply while that menu is open. | POST `/chat/send` or POST `/chat/messages/{id}/edit`, `chat.send`. |
| Send template (CTA under the composer) | Opens the Send Template modal. | Client. |
| Template select | Loads the template variables and header type for the chosen template. | GET `/templates/{id}/preview`, `templates.view`. |
| Template header file input | Uploads the header image, video or PDF needed by the template. | POST `/templates/header-media`, `chat.send` or `templates.create`. |
| Template Send (modal) | Sends the template to the contact. | POST `/chat/send` with type template, `chat.send`. |
| Mark as read (automatic) | When a chat is opened or a new inbound message arrives while open, inbound messages are marked read and unread count is reset. Chat notifications for that contact are cleared. The last inbound WhatsApp message is also marked read on WhatsApp if possible; errors are ignored. | POST `/chat/mark-read`, `chat.view` (also runs on open via `Chat::messages`). |
| Auto refresh (automatic) | Every 3 seconds (10 seconds when the tab is hidden) the list reloads and new messages in the open chat are added. Delivery ticks are refreshed too. | GET `/chat/conversations`, GET `/chat/messages/{id}?after_id=`, `chat.view`. |
| Contact search endpoint `/chat/search` | Exists (messages and contacts search, min 2 characters). Not called from this screen (verified by search of the JS files). | GET `/chat/search`, `chat.view`. |

### Step by step
**Task: Open a chat and read it**
1. Open **Inbox > Team Inbox** in the sidebar. Pick WhatsApp, Messenger or Instagram in the sidebar, or use the channel in the URL.
2. Use the status chips or the scope button to choose a list (for example Open).
3. Click a chat in the list. The latest 50 messages load and the chat is marked read.
4. Scroll up in the timeline to see earlier messages in the loaded set. Older messages beyond the latest 50 cannot be loaded from this screen (see Rules).

**Task: Search and filter the list**
1. Type a name or phone in the search box. The list refreshes after you stop typing for 300 ms.
2. Use the scope button to choose a list type, or the Unread toggle for unread chats only.
3. Use the Chats to show dropdown to change how many chats load.
4. For more filters, open the filter icon. Choose the General status, Unread, Assignee (All, My chats, Unassigned), Group, or an attribute with an operator (is, is not, contains, starts with, has any value, is empty). Click Apply filters.
5. Tick "Show old chats first" to sort oldest first.

**Task: Send a text reply (WhatsApp inside the 24h window)**
1. Open the chat. Check that the 24h banner is not shown.
2. Type in the message box and press Enter (or click Send). The message appears at the bottom with a clock tick until it is sent.
3. The chat status becomes Open after any outgoing message (see Rules).

**Task: Send an attachment**
1. Open the chat inside the 24h window. Click Attach and choose a file (image, PDF, video, audio, or the allowed document types listed in Rules). A toast "File ready" appears.
2. Optionally type a caption in the message box.
3. Click Send. The file uploads and is sent.

**Task: Send a template outside the 24h window (WhatsApp)**
1. Open the chat. The banner "Outside the 24-hour window" and the "24h session closed" box appear.
2. Click Send template (or Template in the header).
3. Pick an approved template. Fill in the variables. If the header needs media, upload the image, video or PDF first. Wait for "Uploaded" before you press Send.
4. Click Send. The template is sent (consent rules apply, see Rules).

**Task: Reply with a quick reply**
1. Click the bolt icon, or type "/" at the start of an empty message box.
2. Type part of the shortcut or title to filter. Use Arrow keys to choose, then Enter or Tab (or click). Esc closes the menu.
3. The reply text is placed in the message box. Review it and press Send.
4. If the list is empty, the menu shows "No quick replies yet" with a link to add some on the Quick Replies page.

**Task: Edit or resend a message you sent**
1. Hover over one of your sent text messages and click the pen icon.
2. The message text is copied to the box. The title says "Edit message" if the message is within 15 minutes and has a WhatsApp id, otherwise "Send again".
3. Change the text (the text must be different) and click Send.
4. If WhatsApp can edit the message, the bubble updates and shows "Edited". Otherwise the new text is sent as a new message and appears at the bottom (see Rules).
5. To leave without sending, click Cancel on the edit bar.

**Task: Add an internal note**
1. Click the sticky-note icon in the thread header to open the notes panel.
2. Type the note in "Add internal note..." and click Add (or press Enter). The note is saved on the contact and is not sent to the customer.

**Task: Assign a chat**
1. In the thread header, pick an agent in the Assign dropdown. The toast shows "Assigned".
2. Pick "Unassigned" to clear the assignment.

**Task: Change the chat status or resolve it**
1. To change the status, pick Open, Pending, Intervened, Chatbot or Resolved in the Status dropdown.
2. To resolve quickly, click the check icon (Resolve). To reopen a resolved chat, click the folder icon (Reopen).
3. After Resolve on WhatsApp, the CSAT question may be sent to the customer if CSAT is on (Settings > Inbox Rules).

**Task: Get an AI reply suggestion**
1. Type part of a reply or leave the box empty. Click the magic icon in the composer.
2. Three suggestions appear above the composer. Click one to copy it into the box. Review it and press Send.

**Task: Get an AI summary of the chat**
1. Click AI Summary in the thread header.
2. The summary of the last 20 messages appears in the modal. Click Copy to copy it.

**Task: Send a payment link (only if Razorpay is set up)**
1. Click the rupee icon in the composer. Enter the amount (INR 1 to INR 5,00,000, up to 2 decimal places) and an optional "For" description (max 200 characters).
2. Click Create link. The text "Please pay INR amount for description" and the link are added to the message box.
3. Review it and click Send. The link expires after 7 days.

**Task: Edit a contact detail from the chat**
1. Click the id card icon in the thread header. The contact side panel opens (see the next section).

### Rules and limits
- **24-hour window (WhatsApp)**: the window is open when the customer's last reply is within 24 hours (contact last reply time, or else the last inbound message that is not an import). The helper is `contact_within_24h_window`. When it is closed, the server accepts only templates on WhatsApp. Free text and attachments return 422 with "Outside the 24-hour window. Only template messages can be sent." Imported history never opens the window.
- **24-hour window (Messenger and Instagram)**: the same check is used. When it is closed, text and attachments return 422 with "Outside the 24-hour messaging window for this channel." Templates are not available on these channels ("Templates are only available on WhatsApp.").
- **Templates (WhatsApp)**: only templates with status APPROVED can be sent (`WhatsAppTemplateSendGuard`). The picker lists up to 100 approved templates, sorted by name. The server rejects pending, rejected, paused and disabled templates with a message.
- **Template consent**: a template is sent only when the contact has a WhatsApp opt-in, or the 24h window is open. Blocked or inactive contacts (status), opted-out contacts (STOP) and contacts paused after a delivery failure are refused. With no opt-in and no open window, the reply says that no opt-in is recorded, and a consent request (Agree or Stop) may be sent instead when one is pending. Free-text replies inside the window are not checked for consent.
- **Template variables**: the placeholder values `name`, `mobile`, `phone` and `email` are replaced with the contact's own values on the server. Any other text is sent as typed. An empty value is sent as "-".
- **Template header media**: IMAGE, VIDEO and DOCUMENT headers need a real file. The upload accepts JPG or PNG (image), MP4 or 3GP (video), and PDF (document), up to 16 MB. WebP and GIF are refused.
- **Attachments**: allowed types are JPG, PNG, WEBP, GIF, PDF, MP3, OGG, AAC, M4A/MP4 audio, MP4, 3GP video, DOCX, DOC, TXT and CSV. Maximum 16 MB. Other types return "File type not allowed: <mime>". Files are stored in the app's upload folder and served from `media/serve/`.
- **Edit (WhatsApp only)**: only your own sent text messages with a WhatsApp id can be edited. Media messages, Messenger and Instagram messages cannot. Edit in place is tried only within 15 minutes and not for imported messages. The WhatsApp Business API has no edit call according to the code comments, so in practice the new text is usually sent again as a new message ("Sent again as a new message."). When that is not possible, the message says the 24-hour window is closed. The new text must differ from the old text.
- **Send again vs edit**: after 15 minutes the bubble is not changed; the text is sent as a new message (needs the 24h window).
- **Status rules**: sending any outgoing message sets the chat status to **Open**. Setting Open also sets a first-response due time 5 minutes ahead. Setting Intervened stores the time. Valid statuses: open, pending, resolved, chatbot, intervened ("closed" is treated as resolved).
- **Auto-assign and first-response target**: when inbound messages arrive, the chat can be assigned automatically and a first-response target is set, from Settings > Inbox Rules. Those rules are not changed on this screen.
- **Assignment**: the agent must be an active user, otherwise "Invalid agent." (422). Assigning also updates the contact's assignee.
- **Contact status**: a contact with status blocked or inactive cannot receive template sends (consent rule above).
- **Opted-out contacts**: STOP is never overridden from this screen.
- **Mark read**: opening a chat resets its unread count and marks inbound messages read.
- **Double-submit protection**: the send button is disabled while a send is running, and a sending flag stops a second send. The server does not check for duplicates.
- **Empty text**: the browser does not send empty text. The server has no empty text check for WhatsApp text (not tested).
- **Message history**: the timeline loads the latest 50 messages. The screen has no "load older" control (the API accepts `before_id`, but the page does not call it).
- **Permissions on the page**: `chat.view` only shows the list and the thread. `chat.send` adds the composer, AI Summary and Template. `chat.assign` shows the Assign dropdown. `chat.close` shows the Status dropdown, Resolve and Reopen. Each action is checked again on the server. The contact side panel edits need `chat.send`.
- **Tenant**: every query runs on the logged-in tenant's database only.
- **Activity log entries** (written with `log_activity` or the activity logger):
  - `send` / `chat`: "Outbound message sent" (every send from the inbox).
  - `send` / `chat`: "WhatsApp message resent" (edit sent as a new message).
  - `update` / `chat`: "WhatsApp message edited".
  - `assign` / `chat`: "Conversation assigned".
  - `status` / `chat`: "Conversation <status>".
  - `create` / `contacts`: "Internal note added from chat".
  - `update` / `contacts`: "Contact attribute ... saved from chat" or "cleared" (attribute save).
  - `create` / `payments`: "Created payment link" (written by the payment link service).
  - Not logged: contact group add or remove (`Chat::contactTag`), mark read, AI requests.
- **Internal notes**: saved with the user id and the current time. There is no limit in the code for the note length (not verified).
- **Quick replies**: placeholders are written as `{{name}}`, `{{mobile}}` or any contact field or attribute key. Unknown keys become an empty text. Shortcuts and limits are set on the Quick Replies page (shortcut letters, numbers, `-` or `_`, max 50 characters, unique; message max 4096 characters).
- **CSAT**: when a WhatsApp chat is resolved and CSAT is on (Settings > Inbox Rules), the question is sent only if the contact is within 24 hours and has not opted out. Each conversation gets at most one question per 24 hours.
- **Payment links**: INR 1 to INR 5,00,000. Description up to 200 characters, HTML stripped, "Payment" when empty. Link expires after 7 days. The link text is only placed in the box; it is sent only when you press Send, so the 24h rule still applies.
- **Attribute values**: saved one field at a time. Values are checked by the attribute type (for example date or dropdown) and the message shows the field name with the error. Clearing a value removes it. The mobile number cannot be changed here ("Mobile number cannot be changed here.").
- **Chatbot status**: stored and shown as "Chatbot". No code in the app libraries acts on it (not verified beyond that).

### If something goes wrong
- **"Outside the 24-hour window. Only template messages can be sent."**: the customer has not written in the last 24 hours. Send an approved template, or wait for the customer to message.
- **"Outside the 24-hour messaging window for this channel."**: same for Messenger or Instagram. Wait for the customer to message again.
- **"Templates are only available on WhatsApp."**: use text on these channels.
- **"Page messaging is not configured. Add Page ID + Page Access Token in Settings."**: fill the Page ID and Page Access Token in Settings.
- **"Instagram inbox is disabled in Settings." / "Messenger inbox is disabled in Settings."**: switch the inbox on in Settings.
- **"Contact has no channel recipient id."**: the contact has no Instagram or Messenger id. Chat with the customer from the channel first.
- **"This chat arrived on the External number, so Meta free-text fails (131047)..."**: the chat came in on the External number but the active provider is Meta. Send a template, or ask the customer to message the Meta number first.
- **"File type not allowed: <type>" / "File exceeds 16MB limit."**: use an allowed file type under 16 MB.
- **"Template not found." / "Template name is required."**: pick the template again from the list.
- **"Selected WhatsApp template is still pending Meta review..." (also rejected, paused, disabled)**: only approved templates can be sent. Sync templates from Meta.
- **"No WhatsApp opt-in is recorded for this contact..." / "Contact opted out of WhatsApp messages (STOP)..."**: the contact has not opted in, or has sent STOP. The contact must send START or agree to the consent request.
- **"Header file type not supported. Upload a JPG/PNG image, MP4 video or PDF document."**: use a file type that matches the template header.
- **Template picker has no variable fields and the header upload does not appear**: the template preview needs `templates.view`. Without it, the fields are not shown and no error is displayed (the code falls back silently).
- **Template header upload says "WhatsApp header images must be JPG or PNG..."**: WebP or GIF was chosen. Save the image as JPG or PNG.
- **"Only sent WhatsApp text can be edited." / "Change the text before sending."**: edit only your own text, and change the text first.
- **"A sent WhatsApp message cannot be changed, and the 24-hour window is closed..."**: use a template instead.
- **"WhatsApp is not ready. Check the WhatsApp settings." (502)**: check the WhatsApp provider settings.
- **"WhatsApp could not send the message right now. Please try again." (502)**: temporary provider failure. Try again later.
- **"Invalid agent."**: the agent is not active. Pick another agent.
- **"AI assistant is not configured or disabled in Settings."**: enable AI and add the key in Settings > AI.
- **"Online payments are not set up. Add your Razorpay keys in Settings > Payments."**: add the keys first. The payment link button is hidden until then.
- **"Razorpay rejected the saved keys..."**: check the key ID and secret in Settings > Payments.
- **"Failed to load conversations"**: reload the page. Check the database and the logs.
- **"Permission denied."**: your role lacks the permission for that action (see the permissions column above).
- **Messages do not appear live**: check that the browser tab is open (polling runs every 3 seconds when visible, 10 seconds when hidden) and that the webhook banner is not shown.

---

## Inbox > Team Inbox > Contact side panel
> **Pre-requisites**
> - Permission `chat.view` to open the panel. `chat.send` to change groups and attribute values (the fields are read-only without it).
> - For custom attributes: attributes defined under Attributes (`/attributes`).
> - WhatsApp consent columns in the database (`php spark migrate`). Without them the consent badge says "Consent not tracked".

**Where:** `/chat` (side panel opened from the id card icon in the thread header) | **Permission:** `chat.view` (edits need `chat.send`) | **Controller:** `Chat::contactPanel`, `Chat::contactTag`, `Chat::saveContactAttribute`

The side panel shows the contact's consent status, groups, core details and custom attributes for the open chat. Agents can add or remove groups and edit values without leaving the chat.

### What you see on the screen
- **Title and mobile**: contact name (or phone) and the phone number.
- **Consent badge**: "WhatsApp opted in" (green), "No WhatsApp opt-in" (yellow), "Opted out (STOP)" (red), or "Consent not tracked" (grey).
- **Full profile link**: opens the contact page in a new tab (`/contacts/{id}`).
- **Groups**: coloured chips for each group, with an x to remove (only with `chat.send`). Below them, an input "Add to group..." with a list of existing groups and an Add button (only with `chat.send`). "No groups" when empty.
- **Details**: Email (text), Country (text), Birthday (date), Status (dropdown: active, inactive, blocked).
- **Attributes**: custom attributes with their type (text, number, date, dropdown, boolean). Shows "(custom)" for attributes not in the definition list. "Manage" link to `/attributes`. "No attributes yet." when none.
- **Close (x)**: closes the panel.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Contact icon in thread header | Opens the panel and loads the contact. Clicking again closes it. | GET `/chat/contact/{contact_id}`, `chat.view`. |
| Full profile | Opens the contact page in a new tab. | Link to `/contacts/{id}`. Permission of that page (not verified here). |
| Group x (remove) | Removes the contact from the group. | POST `/chat/contact-tag` with action remove, `chat.send`. |
| Add (group) or Enter in group input | Adds the contact to an existing group (exact name match) or creates the group if the name is new, then adds it. | POST `/chat/contact-tag` with action add, `chat.send`. |
| Manage (attributes) | Opens the attribute definitions page in a new tab. | Link to `/attributes`. Permission of that page (not verified here). |
| Detail or attribute field (change or Enter) | Saves the value when it changes. Enter blurs the field to save. The field is disabled while saving. | POST `/chat/contact-attribute`, `chat.send`. |

### Step by step
**Task: Add the contact to a group**
1. Click the id card icon in the thread header.
2. Type the group name in "Add to group...". Pick a suggestion or type a new name (max 100 characters).
3. Click Add or press Enter. The chip appears and the toast says "Added to group."

**Task: Remove the contact from a group**
1. Click the x on the group chip. The toast says "Removed from group."

**Task: Update a contact detail or attribute**
1. Change the value in the field and move to another field (or press Enter).
2. The toast shows the saved message. If the value is not valid, the field is marked red and the error shows.

### Rules and limits
- Group names: max 100 characters. A group name typed for the first time is created automatically.
- Removing a group needs the group id. Adding without a group returns "Choose a group."
- Attribute key must start with a letter, then letters, digits or underscore, max 50 characters ("Invalid attribute name.").
- Clearing an attribute value removes it.
- Changing an attribute can trigger the "Attribute updated" automation (nested runs are capped at 3 levels).
- Contact status set to blocked or inactive stops template sends (see the Team Inbox rules).
- Consent (opted in or opted out) is shown only; it is not changed from this panel.
- Activity log: attribute saves are logged (`update` / `contacts`). Group add or remove is not logged in the code.
- Quick reply placeholders use the same values, so a changed attribute affects the next quick reply render.

### If something goes wrong
- **"Contact not found." (404)**: the chat was removed or the contact is deleted. Reload the list.
- **"Choose a group."**: pick or type a group name first.
- **"Group name is too long (max 100 characters)."**: shorten the name.
- **"Invalid attribute name." / "Mobile number cannot be changed here."**: the mobile number is read-only here. Use the contact page to change it.
- **Field shows red border with an error (for example "Date: ...")**: the value does not match the attribute type. Enter a valid value.
- **Fields are greyed out**: you have `chat.view` but not `chat.send`.
- **"Could not load contact"**: reload and try again.

---

## Inbox > Team Inbox > Inbox transfer (export and import)
> **Pre-requisites**
> - Export and backup: `chat.view` and `contacts.export` (both are checked on the server).
> - Import, restore and sample: `chat.view` and `contacts.import` (both are checked on the server). The sample file link needs only `chat.view`.
> - Imported chats are saved as history only. Nothing is sent, no workflow runs, and no 24h window opens.
> - For a full backup restore, the backup ZIP must come from this app (format `sateri-chat-backup`, version 1 or lower).

**Where:** modals on `/chat`: **Export / backup chats** and **Import / restore chats** (menu icon); routes `/chat/transfer/export`, `/chat/transfer/sample`, `/chat/transfer/preview`, `/chat/transfer/import`, `/chat/transfer/backup`, `/chat/transfer/restore/upload`, `/chat/transfer/restore` | **Permission:** `chat.view` and `contacts.export` (export and backup) or `contacts.import` (import and restore) | **Controller:** `InboxTransfer::export`, `InboxTransfer::sample`, `InboxTransfer::preview`, `InboxTransfer::commit`, `InboxTransfer::backup`, `InboxTransfer::restoreUpload`, `InboxTransfer::restore`

Export downloads chats as a CSV (readable and re-importable) or a full backup ZIP (chats, media, contacts, groups, chat status and notes). Import reads a CSV or XLSX chat file, or restores a backup ZIP.

### What you see on the screen
- **Export modal** (only with `contacts.export`):
  - "What to download?": Chat history (CSV) or Full backup (ZIP).
  - "Which chats?": All chats, Specific phone numbers (text area, one per line or comma-separated, with country code), Customer group (dropdown), Open chat (only enabled when a chat is open).
  - From date and To date (optional).
  - Format hints for CSV and backup.
  - Cancel and the download button (label "Download CSV" or "Download backup").
- **Import modal** (only with `contacts.import`), in steps:
  - Upload step: file picker (accepts `.csv`, `.xlsx`, `.zip`), a link "Download sample file", a note about what import does, progress bar for backups.
  - Map step (CSV or XLSX): file name and row count, a table of file columns with a "Saves as" dropdown and a sample value, stats ("N message(s) ready for N number(s)", date range, rows that will be skipped, reasons), and a checkbox "Create contacts for numbers not saved yet (without WhatsApp opt-in)" (ticked by default).
  - Backup step (ZIP): file name, backup summary (source, date, scope, counts of contacts, messages, media, groups, chats, notes, and media missing).
  - Done step: result grid (imported, already imported, skipped, new contacts) and list of skipped rows, or restore results.
  - Choose another file link and Continue button (label changes per step: Continue, Import chats, Restore backup, Import another file).

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Menu > Export / backup chats... | Opens the export modal. Shown only with `contacts.export`. | Client. |
| Menu > Import / restore chats... | Opens the import modal. Shown only with `contacts.import`. | Client. |
| Export modal format (CSV or Full backup) | Changes the hint and the button label. | Client. |
| Export modal scope (All, numbers, group, open chat) | Shows the matching input. | Client. |
| Download CSV (submit) | Downloads the chat history CSV for the chosen scope and dates. Columns: timestamp, mobile, name, direction, type, message, media URL, status. Up to all messages in the chosen scope. | GET `/chat/transfer/export`, `chat.view` and `contacts.export`. |
| Download backup (submit) | Downloads a ZIP with chats, media, contacts, groups, status and notes for the chosen scope. The file is built on the server first, so large inboxes take a while. | GET `/chat/transfer/backup`, `chat.view` and `contacts.export`. |
| Download sample file (link) | Downloads a sample CSV in the import format. | GET `/chat/transfer/sample`, `chat.view`. |
| Choose a file (file input) and Continue (upload step) | For CSV or XLSX: uploads the file and reads its columns. For ZIP: uploads in 1 MB slices, then shows the backup summary. | POST `/chat/transfer/preview` (CSV or XLSX), or POST `/chat/transfer/restore/upload` (ZIP slices), `chat.view` and `contacts.import`. |
| Column mapping dropdown (map step) | Re-checks the stats for the new mapping. | POST `/chat/transfer/preview` with the staged token and mapping, `chat.view` and `contacts.import`. |
| Create contacts checkbox | If off, rows for numbers not saved as contacts are skipped. | Sent with the import request. |
| Import chats (Continue on map step) | Imports the messages with the chosen mapping. | POST `/chat/transfer/import`, `chat.view` and `contacts.import`. |
| Restore backup (Continue on backup step) | Restores the uploaded backup. Adds what is missing only. | POST `/chat/transfer/restore`, `chat.view` and `contacts.import`. |
| Choose another file | Resets the modal to the upload step. | Client. |

### Step by step
**Task: Export chat history as CSV**
1. Open the menu (three dots) in the Team Inbox sidebar and click Export / backup chats.
2. Keep "Chat history (CSV)" selected. Choose the scope: All chats, Specific phone numbers (paste the numbers), Customer group (choose one), or Open chat (only if a chat is open).
3. Optionally set From date and To date.
4. Click Download CSV. The file downloads and a toast says "Preparing export...".

**Task: Make a full backup**
1. Open Export / backup chats and choose "Full backup (ZIP)".
2. Choose the scope and dates.
3. Click Download backup. The toast says "Preparing backup..." and the download starts when it is ready.

**Task: Import a chat export (CSV or XLSX)**
1. Open the menu and click Import / restore chats. Optionally click Download sample file to see the format.
2. Choose a CSV or XLSX file and click Continue. The mapping table appears.
3. Check each file column. "Saves as" must map to Phone number, Date and time (or Date only and Time only), Direction / sender, and Message text or Media URL. Check the stats line.
4. Tick or untick "Create contacts for numbers not saved yet".
5. Click Import chats. The result shows imported, already imported, skipped and new contacts.

**Task: Restore a full backup ZIP**
1. Open Import / restore chats and choose the backup ZIP. Click Continue. The file uploads in slices with a progress percentage.
2. Read the backup summary (source, date, scope, counts). Click Restore backup.
3. The result shows messages restored, already here, new contacts, existing contacts, media files, new groups, chats created and notes.

### Rules and limits
- **Export CSV**: UTF-8 with BOM. One row per message. Sorted by contact, then time. Exported in batches of 2,000 rows. The file is deleted after download.
- **Export scope**: numbers are matched exactly against the contact mobile. Group scope uses the contact's group. Open chat uses the open contact. Deleted contacts are never exported. Date filters are inclusive of the whole day.
- **Scope errors**: "Paste at least one phone number to export.", "Choose a customer group to export.", "Open a chat first to export it."
- **Import file**: CSV or XLSX, max 20 MB, max 50,000 rows (the first 50,000 are used; the preview shows "(first 50,000 only)").
- **Required columns**: phone number, direction, date (timestamp or date and time), and message text or media URL. Without them the import fails with "Map these columns before importing: ...".
- **Row rules**: phone must be 8 to 15 digits. Date must be readable and not in the future. Direction must map to inbound or outbound (words such as customer, agent, bot are recognised). A row needs text or a media URL with http or https. Rows that fail are skipped with a reason.
- **Duplicates**: each imported message gets an id from phone, direction, time, text and media. Importing the same file again skips rows already imported ("already imported").
- **Imported messages**: saved as history with the id prefix `import:`. They are marked read and never open the 24h window. Imported messages cannot be edited in place.
- **Contacts**: new numbers create contacts (channel WhatsApp, status active) when the checkbox is on. Existing contacts are matched by phone. Import never changes WhatsApp opt-in.
- **Staged files**: an uploaded import file is kept until the import ends. Expired staging gives "Import file expired. Upload the file again.".
- **Backup ZIP**: restoring needs a file made by this app. Limits in code: ZIP max 2 GB, upload slices of 1.5 MB, media total max 5 GB per restore. A per-file media limit of 100 MB is defined (where it is enforced was not verified).
- **Restore rules**: additive only. Existing chats, contacts and chat status are kept. Messages already present are skipped, so a second restore is safe. Nothing is sent, no workflow runs, restored messages never open the 24h window. WhatsApp opt-in is restored only for contacts with no consent record here, and opt-outs are always kept.
- **Permissions**: both checks run on each request, so a user needs both `chat.view` and the transfer permission.
- **Activity log entries**: `export` / `chat` (export or backup downloaded, with the row count), `import` / `chat` ("Imported N chat messages"), `restore` / `inbox_transfer` ("Chat backup restored", with counts).

### If something goes wrong
- **"Upload a CSV or XLSX file."**: choose a `.csv` or `.xlsx` file. Other types are not accepted.
- **"File exceeds the 20 MB limit. Split it into smaller files."**: split the file.
- **"The file has no chat rows."**: the file has no data rows, or it is empty.
- **"Map these columns before importing: ..."**: map the listed columns (phone, direction, date, message or media URL).
- **"Could not check the file."**: the staged file expired or the mapping was not accepted. Upload the file again.
- **"Import file expired. Upload the file again."** / **"Invalid import session. Upload the file again."**: upload the file again.
- **Skipped rows with reasons**: "missing or invalid phone number", "unreadable or future date", "unknown direction (use inbound / outbound)", "empty message", "is not a saved contact" (when contact creation is off).
- **"This is not an inbox backup file. Use Download backup to create one."**: the ZIP is not a backup from this app.
- **"This backup was made by a newer version of the app. Update the app first."**: update the app.
- **"Backup file is larger than 2 GB."**: the backup is too big to restore.
- **"Upload was interrupted. Choose the backup file again."** / **"Upload session expired. Choose the backup file again."**: choose the file again.
- **"Backup upload expired. Upload the backup again."**: upload again.
- **Backup download is slow**: large inboxes with many media files take a minute or more.
- **Export or import button missing from the menu**: your role lacks `contacts.export` or `contacts.import`.



## Inbox > Quick Replies
> **Pre-requisites**
> - Permission `chat.view` to see the list and to use `/` in the inbox.
> - Permission `chat.send` to add, edit or delete a quick reply.
> - Table `quick_replies` must exist. If not, run `php spark migrate`. The page shows a warning and the Add button stays hidden.
> - No cron job is needed.

**Where:** `/quick-replies` | **Permission:** `chat.view` (view), `chat.send` (add, edit, delete) | **Controller:** `QuickReplies::index`

Quick replies are saved answers. Agents type `/` and a shortcut in the inbox message box to insert one. A reply can hold placeholders such as `{{name}}`. They are filled with the contact's data when the reply is inserted.

### What you see on the screen
- **Header:** Add quick reply button. Shown only with `chat.send` and when the table exists.
- **Card "Quick replies":** hint text "In the inbox, type / in the message box to insert one".
- **Warning (only when the table is missing):** "Quick replies table is missing. Run php spark migrate to enable this page."
- **Table:**
  - Shortcut: shown as `/shortcut` in code font. Default sort A to Z.
  - Title.
  - Message: cut to one line. Full text on hover.
  - Action (edit and delete icons): only with `chat.send`.
  - Search box searches Shortcut, Title and Message.
  - Empty text: "No quick replies yet. Add common answers (price, address, timings) so agents reply in one click."
- **Add or Edit modal (only with `chat.send`):**
  - Shortcut: required. Prefix "/" is shown. Max 50 characters. Letters, numbers, `_` and `-` only.
  - Title: optional. Max 100 characters.
  - Message: required. Textarea, 5 rows, max 4096 characters.
  - Placeholder chips under Message: `name`, `mobile`, `email`, and every defined contact attribute key. Click a chip to insert it at the cursor.
  - Buttons: Cancel, Save.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Add quick reply (header) | Opens an empty form | `chat.send` (page check, button hidden without it) |
| Edit (row, pencil) | Opens the form filled with this row. Shortcut can be changed | Save goes to `POST /quick-replies/{id}`, `chat.send` |
| Delete (row, trash) | Asks to confirm "Delete "/shortcut"?", then deletes the row | `POST /quick-replies/{id}/delete`, `chat.send` |
| Save (modal, new) | Creates a reply. Page reloads | `POST /quick-replies`, `chat.send` |
| Save (modal, edit) | Updates a reply. Page reloads | `POST /quick-replies/{id}`, `chat.send` |
| Cancel (modal) | Closes the modal | None |
| Placeholder chip | Inserts `{{key}}` at the cursor in Message | None (client only) |
| Table data load | Loads the rows for the table | `GET /quick-replies/data`, `chat.view` |
| Chat composer `/` menu (inbox, not on this page) | Shows matching replies for the open contact | `GET /chat/quick-replies?contact_id=...`, `chat.view` |

Confirm dialog buttons: "Yes, delete" (delete) and Cancel.

### Step by step
**Task: Add a quick reply**
1. Click Add quick reply.
2. Type the Shortcut, for example `price`. Do not type the slash.
3. Optional: type a Title. If you leave it empty, the title is made from the shortcut. Example: `price_list` becomes "Price list".
4. Type the Message. To add a contact value, click a chip such as `{{name}}` at the place you want it.
5. Click Save. The toast says "Quick reply added." and the page reloads.

**Task: Edit a quick reply**
1. Click the pencil icon on the row.
2. Change the fields. Shortcut can be changed too.
3. Click Save. The toast says "Quick reply updated." and the page reloads.

**Task: Delete a quick reply**
1. Click the trash icon on the row.
2. Click "Yes, delete" in the dialog.
3. The row is removed from the table. The toast says "Quick reply deleted."

**Task: Use a quick reply in the inbox (chat screen)**
1. Open a conversation that is inside the 24-hour window.
2. Type `/` in the message box. The menu opens with up to 30 matches.
3. Matching is by shortcut start or by text in the title.
4. Use Arrow Up and Arrow Down to move. Press Enter or Tab to insert. Press Escape to close. Clicking an item also works.
5. If the box holds only `/query`, the reply replaces it. Otherwise the reply is added after the text, with a space.
6. Placeholders are filled with the open contact's values. Send as usual.
7. The button next to the message box opens the same menu.

### Rules and limits
- Shortcut rules (server):
  - Saved in lower case. Upper-case input is converted.
  - Only a-z, 0-9, `_` and `-`. Must start with a letter or number. Max 50 characters.
  - No spaces.
  - Must be unique. Checked against other rows (the row being edited is ignored).
- Title: max 100 characters. Longer text is cut to 100 without an error.
- Title empty: made from the shortcut. `_` and `-` become spaces and the first letter is capitalised.
- Message: required (empty or only spaces is refused). Max 4096 characters (WhatsApp limit).
- Placeholder syntax is `{{key}}`. Keys can use letters, numbers, `_`, `.`. A `contact.` prefix is allowed.
- Unknown placeholders become empty text.
- Placeholder values come from the contact's core fields (name, mobile, email, country, notes, status, birthday) and its custom attributes.
- Edit: no field is locked.
- Delete is a hard delete of the row. The model has no soft delete.
- The Save button is disabled while the request runs (double-submit guard in `simple-crud.js`). The Delete button has no such guard.
- Inbox menu: each contact's list is cached in the browser until the page is reloaded. A change made here shows in the inbox only after the inbox page is reloaded.
- Inbox menu opens only when the message box starts with `/` and the chat is inside the 24-hour window. Outside it, the button shows "Outside 24h window - use Template".
- Activity log entries (module `quick_replies`):
  - Save (new or edit): action `create` or `update`, description "Quick reply /shortcut saved".
  - Delete: action `delete`, description "Quick reply deleted".
- AJAX or `?json=1` on `GET /quick-replies` returns all replies as JSON. The page does not use it.

### If something goes wrong
- "Quick replies table is missing. Run php spark migrate to enable this page.": run the migration. The Add button stays hidden until then.
- "Shortcut must use letters, numbers, - or _ (no spaces), e.g. price.": remove spaces and other symbols.
- "Shortcut /xyz is already used.": choose another shortcut, or edit the existing reply.
- "Enter the reply message.": the Message is empty.
- "Message is too long (WhatsApp limit is 4096 characters).": shorten the message.
- "Quick reply not found." (404): the reply was deleted by someone else. Reload the page.
- Inbox menu says "No quick replies yet. Add quick replies": no replies exist, or the table is missing.
- Inbox menu says "Could not load quick replies": network problem, or the user lacks `chat.view`.
- A placeholder shows empty in the chat: the contact has no value for that key, or the key name is wrong. Check the key on the Custom Attributes page.
- Save shows "Could not save": network or server error. Try again and check the application log.



## Data > Contacts > List
> **Pre-requisites**
> - Permission `contacts.view` to open the page and load the table.
> - Buttons and bulk actions show only when you also have the matching permission (see Buttons and actions).
> - WhatsApp consent columns and filter need the database migrations to be run. Without them the consent filter is ignored.
> - External platform and ElintOm sync buttons need the integrations set up (see Data > Contacts > Sync).

**Where:** `/contacts` | **Permission:** `contacts.view` | **Controller:** `Contacts::index` (table data comes from the same method through `datatable()`)

This is the main Contacts screen. It lists your customers (contacts), shows the WhatsApp consent of each one, and gives you the filters, search, bulk actions and the Add, Import, Export and sync buttons.

### What you see on the screen
- **Five cards at the top.** They refresh after every table reload, delete, archive or import.
  - Total Audience: contacts that are not archived and not deleted.
  - WhatsApp Opt-in: contacts that are not archived and have opt-in recorded.
  - Active Contacts: contacts that are not archived and have status Active.
  - Customer Groups: number of all groups (tags) in the system.
  - Archived Leads: archived contacts. Click this card to show only archived contacts.
- **Filter bar** (one row of dropdowns and inputs; every filter applies as soon as it changes):
  - Status: All statuses, Active, Inactive, Blocked.
  - Groups: All groups, or one group.
  - Archived: Active leads (default) or Archived leads.
  - Source: All sources, or one value from the contact source list.
  - WhatsApp consent: All WhatsApp consent, Opted in, No opt-in, Opted out (STOP), Paused (failed).
  - Agent: All agents, or one active user (contacts assigned to that user).
  - Attribute: Any attribute, or one contact attribute. After you choose one, an operator dropdown and a Value box appear.
  - Operators: is, is not, contains, starts with, has any value, is empty. The Value box is hidden for "has any value" and "is empty".
  - Date added: From date and To date.
  - Reset icon button: clears all filters and reloads the table.
- **Search box** above the table (DataTables search). It matches name, mobile and email.
- **Bulk action bar.** It slides down when at least one row is ticked. It shows the number selected and the buttons for bulk actions (see Data > Contacts > Bulk actions).
- **Table columns:**
  - Checkbox (select all rows on the page in the header).
  - Contact: round initial, name and contact ID.
  - Mobile.
  - Email.
  - Groups: group badges.
  - Status and Consent: status badge (Active, Inactive, Blocked) plus WhatsApp consent badge (Opted in, Opted out, Paused, No opt-in).
  - Last Activity: last message time.
  - One column per contact attribute (from Contacts > Attributes).
  - Actions: View, Edit and Delete icons.
- **Table footer:** "from - to of total", page size dropdown (10, 25, 50, 100, All; default 25), and page buttons. Empty table shows "No contacts found". No matches shows "No matching contacts".
- **Modals:** Bulk Groups, WhatsApp Consent, Set Attribute, Duplicate Mobiles, and Contact Details (opened by clicking a row).

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Add Contact | Opens the create form | `GET /contacts/create` / `contacts.create` (button shown only with this permission) |
| Import | Opens the import wizard | `GET /contacts/import` / `contacts.import` (button shown only with this permission) |
| Export | Downloads the contacts CSV with the current filters | `GET /contacts/export` / `contacts.export` (button shown only with this permission) |
| More > Find Duplicate Mobiles | Lists mobiles that appear on more than one contact in a modal | `GET /contacts/duplicates` / `contacts.view` (the menu item has no permission check in the view) |
| More > Sync External Platform contacts | Pulls the contact directory from the External platform | `POST /contacts/sync-cheerio` / `contacts.import` |
| More > Sync ElintOm Leads | Runs the ElintOm lead sync | `POST /contacts/sync-elintom` / `contacts.import` |
| Reset icon (filter bar) | Clears every filter and reloads the table | No server call. Uses the table data route with `contacts.view` |
| Archived Leads card | Sets the Archived filter to Archived leads | No server call |
| Header checkbox | Ticks or unticks all rows on the current page | No server call |
| Row checkbox | Selects one contact for bulk actions | No server call |
| Row View icon | Opens the contact profile | `GET /contacts/{id}` / `contacts.view` |
| Row Edit icon | Opens the edit form | `GET /contacts/{id}/edit` / `contacts.edit` |
| Row Delete icon | Asks for confirmation and deletes the contact | `POST /contacts/{id}/delete` / `contacts.delete` |
| Click on a row (not on a button or checkbox) | Opens the Contact Details modal with Full Page and Edit links | No server call |
| Bulk Groups | Opens the Bulk Groups modal | Needs `contacts.edit` |
| WhatsApp consent (bulk) | Opens the WhatsApp Consent modal | Needs `contacts.edit` |
| Set attribute | Opens the Set Attribute modal | Needs `contacts.edit` |
| Archive / Restore | Archives the selected contacts, or restores them when the Archived filter is on | `POST /contacts/bulk-archive` / `contacts.edit` |
| Bulk delete | Deletes the selected contacts | `POST /contacts/bulk-delete` / `contacts.delete` |
| Cancel (bulk bar) | Clears the selection | No server call |
| Select all N contacts (link) | Selects every contact that matches the filters, not only the page | No server call. The action later resolves the list on the server |
| Clear selection (link) | Clears the "all matching" selection | No server call |
| Page size dropdown and page buttons | Change the page size and page | `GET /contacts` (AJAX) / `contacts.view` |

### Step by step
**Task: Find a contact**
1. Open Contacts from the menu.
2. Type a name, mobile or email in the search box. The table updates by itself.
3. Pick one or more filters in the filter bar. Each filter applies right away.
4. Click Reset (the undo icon) to clear all filters.

**Task: Open or edit a contact**
1. Click the row to see the Contact Details modal. Use Full Page to open the profile, or Edit to open the form.
2. Or click the View or Edit icon in the Actions column.

**Task: Sort the list**
1. Click a column header. Sorting works on Contact, Mobile, Email, Status and Last Activity, and on attribute columns.
2. The default order is newest contact first.

### Rules and limits
- The list never shows deleted contacts. Archived contacts show only with the Archived leads filter.
- The page size is capped at 10,000 rows per request. "All" is sent as 10,000.
- Sortable columns: Contact (name), Mobile, Email, Status, Last Activity and attribute columns. The checkbox, Groups and Actions columns cannot be sorted.
- Search uses "contains" on name, mobile and email. Notes are not searched here.
- Date added filters use the created date. Both dates are included. A date that is not a valid YYYY-MM-DD value is ignored.
- The Source filter uses the `source` value saved in the contact's custom fields.
- WhatsApp consent filter values:
  - Opted in: consent recorded and not opted out.
  - No opt-in: no consent recorded and not opted out.
  - Opted out (STOP): the customer sent STOP.
  - Paused (failed): sending to this number is paused for a time after delivery failures.
- Attribute value filters ignore an empty value, except for "has any value" and "is empty".
- Every table request needs the `contacts.view` permission. Without it the request gets a 403 "Permission denied." response.
- Viewing the list writes no activity log entry.

### If something goes wrong
- "Permission denied." (403): you do not have `contacts.view`. Ask an admin for the permission.
- Table says "No contacts found": there are no contacts at all, or the Archived filter is on and nothing is archived.
- Table says "No matching contacts": the search or filters match nothing. Click Reset.
- WhatsApp consent filter has no effect: the consent columns are missing. Run the database migrations.
- Attribute columns are missing: they come from Contacts > Attributes. Check the attribute is defined there (not verified in detail here).

---

## Data > Contacts > Create
> **Pre-requisites**
> - Permission `contacts.create`.
> - Groups and attributes are optional. Create them first in Customer groups and Contacts > Attributes if you want to use them on the form.

**Where:** `/contacts/create` (form) and `POST /contacts` (save) | **Permission:** `contacts.create` | **Controller:** `Contacts::create` (form), `Contacts::store` (save)

Creates one new contact. The same form is used to edit a contact (see Data > Contacts > Edit).

### What you see on the screen
- Page title: Create Contact. Compact card titled Contact Information. Fields marked with a red star are required.
- **Full Name:** optional, max 150 characters. Placeholder example name.
- **Mobile:** required. A country code dropdown sits in front of the number box. The number box holds up to 25 characters on the form. The server allows up to 30 characters.
- **Email Address:** optional, must be a valid email, max 191 characters.
- **Country:** text, max 80 characters. It is filled from the mobile number when possible. If not, it shows India.
- **Status:** Active (default), Inactive or Blocked.
- **Birthday:** optional date.
- **Source:** optional text, max 100 characters. It is saved as the `source` custom field. It appears in the list Source filter.
- **Customer Groups / Lists:** a dropdown with a checkbox for each group. Also a "+ New Group" link that opens Customer groups in a new tab.
- **Internal Notes:** optional text area.
- **Custom Attributes:** a collapsible section (Optional). It shows the defined attributes as inputs. It opens by itself when the contact has values for them. A link to Attributes is shown to users with `contacts.view`.
- **Hidden fields (not visible on screen):**
  - `wa_opt_in` is always sent as 1.
  - `wa_opt_in_source` is always sent as `direct_input`.
  - `assigned_to` keeps the current agent value. There is no agent field on this form.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Cancel | Goes back to the list without saving | Link to `/contacts` (no permission check) |
| Save Contact | Saves the new contact | `POST /contacts` / `contacts.create` (CSRF checked) |
| Country code dropdown | Chooses the dialling code used to check the mobile number | Form field only |
| Customer Groups checkboxes | Adds the contact to the chosen groups | Form field (`tag_ids[]`) |
| Attribute inputs | Saves custom attribute values | Form fields (`attr_key[]`, `attr_value[]`) |

### Step by step
**Task: Add a contact**
1. Click Add Contact on the Contacts screen.
2. Pick the country code and type the mobile number. The number is required.
3. Fill in name, email, country, status, birthday and source if you have them.
4. Tick the groups the contact belongs to.
5. Add notes and attribute values if needed.
6. Click Save Contact. The profile opens with the message "Contact created."

### Rules and limits
- Mobile number is checked with the chosen country code. A number that is not valid is rejected with the message from the phone check.
- Mobile numbers must be unique among WhatsApp contacts. A duplicate gives "A contact with this mobile number already exists."
- Name, email, mobile, status and the other fields are validated on the server. Status must be active, inactive or blocked.
- Custom attribute values are checked against each attribute's type. A bad value stops the save and shows the error.
- The Source value is stored as `custom_fields.source`.
- Because the hidden fields always send WhatsApp opt-in, saving this form records WhatsApp opt-in for the new contact with source Direct input / Admin. There is no checkbox on this form to turn it off. A contact that is already opted out is not changed.
- The "contact created" flow also runs automation triggers (contact created, and tag added for each group). Errors in automations are logged and do not stop the save.
- Log entry: `create` in module `contacts` ("Contact created").
- The save is not protected against double clicks by a server token. Click once.

### If something goes wrong
- "A contact with this mobile number already exists." Open the existing contact from the list or Duplicates page.
- Validation errors show under the fields. The form keeps the values you typed.
- Mobile number error from the phone check: check the country code and the number length.
- "Permission denied.": you need `contacts.create`.

---

## Data > Contacts > Profile
> **Pre-requisites**
> - Permission `contacts.view` to open the profile.
> - Edit, Delete, consent buttons and erase need `contacts.edit` or `contacts.delete` (see below).
> - Chat button needs `chat.view`.
> - Notes and messages need the chat data to exist for the contact (messages show only if the contact has messages).

**Where:** `/contacts/{id}` | **Permission:** `contacts.view` | **Controller:** `Contacts::show`

Shows one contact in full: details, attributes, WhatsApp consent, messages and internal notes.

### What you see on the screen
- **Header card:** round initials, name (or "Unknown" when there is no name), mobile, email, status badge, WhatsApp consent badge, group badges.
- **Header stats:** Messages (total count), Last message, Last reply.
- **Details panel:** Mobile, Email, Country, Birthday, Assigned to (agent name), Channel, External ID, Created, Updated. Empty values show a dash.
- **Attributes panel:** each attribute value. Shows "No attributes yet." when there are none. Edit link shown with `contacts.edit`.
- **WhatsApp consent panel:** status badge, Opt-in source, Opt-in date, Opt-in asked (when a request was sent and there is no opt-in), Opted out date (if opted out), Paused until and the reason (if paused). Action buttons are described below.
- **Erase customer data link** at the bottom of the consent panel (only with `contacts.delete`).
- **Messages tab** (default): the latest 100 messages in date order, with day separators. Each bubble shows type, campaign number (if from a campaign), text (max 600 characters) and time. Outgoing messages show a status badge. The header shows "Showing latest N of M" when there are more messages. Shows "No WhatsApp messages for this contact yet." when empty. An "Open Team Inbox" link appears with `chat.view`.
- **Notes tab:** a text box "Add internal note..." with Add note, then the list of existing notes. Shows "No notes yet." when empty.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Back | Goes back to the list | Link to `/contacts` |
| Edit | Opens the edit form | `GET /contacts/{id}/edit` / `contacts.edit` |
| Delete | Confirms and deletes the contact | `POST /contacts/{id}/delete` / `contacts.delete` |
| Chat | Opens the team inbox for this contact | Link to `/chat?contact_id={id}` / `chat.view` |
| Edit (Attributes panel) | Opens the edit form | `GET /contacts/{id}/edit` / `contacts.edit` |
| Record opt-in | Records WhatsApp opt-in with the chosen source | `POST /contacts/{id}/consent` (action `opt_in`) / `contacts.edit`. Shown only when not yet opted in |
| How was consent given? (dropdown) | Chooses the opt-in source. Required before Record opt-in | Form field (`source`) |
| Request opt-in | Sends the Agree / Stop opt-in message on WhatsApp | `POST /contacts/{id}/consent` (action `request_opt_in`) / `contacts.edit`. Shown only when not yet opted in |
| Opt out | Records opt-out for this contact (asks for confirmation) | `POST /contacts/{id}/consent` (action `opt_out`) / `contacts.edit`. Shown when not opted out |
| Clear pause | Clears the paused state for this number | `POST /contacts/{id}/consent` (action `clear_suppression`) / `contacts.edit`. Shown only when paused |
| Erase customer data (deletion request) | Permanently erases the customer's data (see Data > Contacts > Erase customer data) | `POST /contacts/{id}/erase` / `contacts.delete` |
| Add note | Saves an internal note for this contact | `POST /chat/note` (not part of the Contacts routes; not verified in detail) |
| Open Team Inbox (link in Messages tab) | Opens the chat for this contact | Link to `/chat?contact_id={id}` / `chat.view` |

### Step by step
**Task: Check a contact's history**
1. Open the contact from the list.
2. Read the header and Details panel.
3. Use the Messages tab to see the last 100 messages. Use Open Team Inbox to reply.

**Task: Add a note**
1. Open the Notes tab.
2. Type the note in the box and click Add note. The note appears at the top of the list.

### Rules and limits
- A contact that does not exist, or is deleted, redirects to the list with "Contact not found."
- Messages show the latest 100 only.
- Attribute values show only attributes that have values or are defined for the contact (as built by the attribute service).
- Consent actions use the rules in Data > Contacts > WhatsApp consent. An opted-out customer can be changed only by the customer (START on WhatsApp).
- The Add note button is disabled while the note is being saved. The note text cannot be empty.

### If something goes wrong
- "Contact not found.": the contact was deleted or the link is wrong. Go back to the list.
- "Run database migrations to enable WhatsApp consent.": the consent action needs the consent columns. Run the migrations.
- "This customer opted out with STOP. Only they can opt back in by sending START on WhatsApp.": the operator cannot record opt-in for a customer who sent STOP.
- "Consent update failed" or "Failed to add note": try again. If it keeps failing, check the activity log.

---

## Data > Contacts > Edit
> **Pre-requisites**
> - Permission `contacts.edit` to open the form and save.
> - The contact must exist and not be deleted.

**Where:** `/contacts/{id}/edit` (form) and `POST /contacts/{id}` (save) | **Permission:** `contacts.edit` | **Controller:** `Contacts::edit` (form), `Contacts::update` (save)

Changes one contact. It uses the same form as Create, with the current values filled in.

### What you see on the screen
- Page title: Edit Contact. The fields are the same as in Data > Contacts > Create.
- The form has the current name, mobile, email, country, status, birthday, source, groups, notes and attribute values.
- The footer has a Delete Contact button (only with `contacts.delete`) on the left, and Cancel and Update Contact on the right.
- Hidden fields are the same as on the create form. `assigned_to` keeps the current agent value.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Cancel | Goes back to the list without saving | Link to `/contacts` |
| Update Contact | Saves the changes | `POST /contacts/{id}` / `contacts.edit` (CSRF checked) |
| Delete Contact | Confirms and deletes the contact | `POST /contacts/{id}/delete` / `contacts.delete` |
| Other fields | Same as the create form | See Data > Contacts > Create |

### Step by step
**Task: Change a contact**
1. Open the contact and click Edit.
2. Change the fields you need. Tick or untick groups.
3. Click Update Contact. The profile opens with the message "Contact updated."

### Rules and limits
- The same validation as the create form applies (mobile required and unique, email format, status values).
- Groups: the saved group list is replaced by the groups ticked on the form. Unticking all groups removes the contact from every group.
- The mobile number is checked against all other contacts. Your own number is not counted as a duplicate.
- A new value that is not valid for an attribute's type stops the save.
- When custom attributes change, the attribute service records the change (`notifyChanges`). Details of that service are not verified here.
- Opt-in from the hidden fields is applied the same way as on create (see the create rules). A contact that is opted out is not changed.
- The activity log records `update` in module `contacts` with the old and new value of each changed core field. Empty values are shown as "(empty)".

### If something goes wrong
- "Contact not found.": the contact was deleted. Go back to the list.
- "A contact with this mobile number already exists.": another contact has the same number. Open that contact instead.
- Changes do not stick: check the validation message under the fields.

---

## Data > Contacts > Delete
> **Pre-requisites**
> - Permission `contacts.delete`.
> - The contact must exist and not be deleted already.

**Where:** `POST /contacts/{id}/delete` | **Permission:** `contacts.delete` | **Controller:** `Contacts::delete`

Deletes one contact. The contact is soft deleted: the row is kept but marked as deleted, and it is hidden from the list, search and other lookups. Messages and other records are not erased. For a full erase use Data > Contacts > Erase customer data.

### What you see on the screen
- A confirmation dialog titled "Delete Contact?" with the text "This cannot be undone." (the text comes from the Delete button in the list, the profile and the edit form).

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Row Delete icon (list) | Confirms and deletes the contact | `POST /contacts/{id}/delete` / `contacts.delete` |
| Delete (profile header) | Confirms and deletes the contact | `POST /contacts/{id}/delete` / `contacts.delete` |
| Delete Contact (edit form footer) | Confirms and deletes the contact | `POST /contacts/{id}/delete` / `contacts.delete` |

### Step by step
**Task: Delete one contact**
1. Click the Delete icon in the list, or the Delete button on the profile or edit form.
2. Confirm in the dialog.
3. The list reloads (or the list page opens) with "Contact deleted."

### Rules and limits
- The contact is soft deleted (`deleted_at` is set). It does not disappear from the database.
- A deleted contact is brought back by an import or an External platform sync that has the same mobile number. The restore clears the deleted and archived marks. Check this before you rely on delete.
- Log entry: `delete` in module `contacts` ("Contact deleted").
- The dialog says it cannot be undone. Restoring is possible only through an import or a sync with the same number (see above).
- Delete from the list returns JSON. From the profile and form it redirects to the list.

### If something goes wrong
- "Contact not found.": the contact is already deleted or the ID is wrong.
- "Permission denied.": you need `contacts.delete`.

---

## Data > Contacts > Erase customer data
> **Pre-requisites**
> - Permission `contacts.delete`.
> - Use this only for a customer's deletion request (privacy request). It cannot be undone.

**Where:** `POST /contacts/{id}/erase` (button on the profile page) | **Permission:** `contacts.delete` | **Controller:** `Contacts::erase` (uses `ContactErasureService`)

Erases all personal data of one customer and keeps only the mobile number as opted out, so the number is never messaged again.

### What you see on the screen
- On the profile page, in the WhatsApp consent panel: a link button "Erase customer data (deletion request)".
- A confirmation dialog titled "Erase all data for this customer?" with the text: messages, chats, notes, tags and history are permanently deleted, only the mobile number is kept as opted-out, this cannot be undone. Button: Erase data.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Erase customer data (deletion request) | Erases the customer's data after confirmation | `POST /contacts/{id}/erase` / `contacts.delete` |
| Erase data (dialog button) | Confirms the erase | Same request |

### Step by step
**Task: Erase a customer on request**
1. Open the customer's profile.
2. Click Erase customer data (deletion request).
3. Read the dialog and click Erase data.
4. The page shows "Customer data erased. The number is kept only as opted-out so it is never messaged again." and returns to the list after a short delay.

### Rules and limits
- Permanent deletion of rows:
  - All rows that belong to the contact's conversations (any table with a `conversation_id` column).
  - All rows in any table with a `contact_id` column, except the contacts table.
- The contact row is kept. These fields are cleared: name, country, email, notes, birthday, custom fields, assigned agent, last message time, last reply time, external ID and opt-in source.
- The contact row is set as:
  - Status: inactive.
  - WhatsApp opt-in: off.
  - Opted-out time: the existing opt-out time, or now.
  - Pause: cleared.
  - Pause reason: "Customer data erased on request".
  - Deleted: now (soft delete).
- The mobile number is kept.
- The erase runs in one database transaction. Foreign key checks are turned off during the step. If anything fails, nothing is changed and the message is "Could not erase contact data. Nothing was changed."
- Log entry: `erase` in module `contacts` with the number of rows removed per table.
- Erase is irreversible. A later import of the same number brings the contact back but it stays opted out (no new opt-in is recorded for an existing contact).

### If something goes wrong
- "Contact not found.": the contact does not exist.
- "Could not erase contact data. Nothing was changed.": try again. If it keeps failing, check the server log.
- "Permission denied.": you need `contacts.delete`.

---

## Data > Contacts > Bulk actions
> **Pre-requisites**
> - The bulk bar appears only with `contacts.edit` or `contacts.delete`.
> - Each button needs its own permission (see below).
> - WhatsApp consent bulk action needs the consent columns (migrations).

**Where:** `POST /contacts/bulk-delete`, `POST /contacts/bulk-archive`, `POST /contacts/bulk-tags`, `POST /contacts/bulk-consent`, `POST /contacts/bulk-attribute` | **Permission:** `contacts.delete` (bulk delete), `contacts.edit` (all others) | **Controllers:** `Contacts::bulkDelete`, `Contacts::bulkArchive`, `Contacts::bulkTags`, `Contacts::bulkConsent`, `Contacts::bulkAttribute`

Changes many contacts at once. Select rows with the checkboxes, or use "Select all N contacts" to act on every contact that matches the filters.

### What you see on the screen
- Bulk bar with: a green badge showing the number selected, a note "Apply bulk actions to selected contacts:", a hint line for "select all", and the action buttons.
- "All N matching contacts are selected." with a Clear selection link (when all matching is on).
- "All N on this page are selected." with a "Select all N contacts" link (when the page is fully ticked and there are more matching contacts).
- **Bulk Groups modal:** Action dropdown (Add to groups, Remove from groups), group multi-select (hold Ctrl to pick several), Cancel and Apply Changes.
- **WhatsApp Consent modal:** Action dropdown (Record opt-in, Opt out), "How did they give consent?" dropdown (shown only for opt-in), a note that opt-in must have proof, Cancel and Apply Consent.
- **Set Attribute modal:** Attribute dropdown (name, mobile and notes are not listed), Value box (max 1000 characters; a list box is used for attributes with fixed options; leave empty to clear), a link to Manage attributes, Cancel and Apply.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Bulk groups | Opens the Bulk Groups modal | Opens modal (needs `contacts.edit`) |
| Apply Changes (Bulk Groups) | Adds or removes the chosen groups for the selected contacts | `POST /contacts/bulk-tags` / `contacts.edit` |
| WhatsApp consent | Opens the WhatsApp Consent modal | Opens modal (needs `contacts.edit`). Asks you to select contacts first |
| Apply Consent | Records opt-in or opt-out for the selected contacts | `POST /contacts/bulk-consent` / `contacts.edit` |
| Set attribute | Opens the Set Attribute modal | Opens modal (needs `contacts.edit`). Asks you to select contacts first |
| Apply (Set Attribute) | Sets or clears one attribute for the selected contacts | `POST /contacts/bulk-attribute` / `contacts.edit` |
| Archive / Restore | Archives the selected contacts, or restores them when the Archived filter is on | `POST /contacts/bulk-archive` / `contacts.edit` |
| Bulk delete | Soft deletes the selected contacts after confirmation | `POST /contacts/bulk-delete` / `contacts.delete` |
| Cancel | Clears the selection | No server call |
| Select all N contacts / Clear selection | Switches between page selection and all matching contacts | No server call |

### Step by step
**Task: Add or remove groups for many contacts**
1. Tick the contacts (or select all matching).
2. Click Bulk groups.
3. Choose Add to groups or Remove from groups.
4. Pick one or more groups.
5. Click Apply Changes. Toast: "Tags updated for selected contacts." (the group update message).

**Task: Record WhatsApp consent for many contacts**
1. Tick the contacts.
2. Click WhatsApp consent.
3. Choose Record opt-in (customers agreed) or Opt out (stop all WhatsApp marketing).
4. For opt-in, choose how the consent was given. It is required.
5. Click Apply Consent.

**Task: Set an attribute for many contacts**
1. Tick the contacts.
2. Click Set attribute.
3. Choose the attribute and type or pick a value. Leave empty to clear.
4. Click Apply. For a clear, confirm the "Clear this attribute?" dialog.

**Task: Archive or restore contacts**
1. Tick the contacts. Archive is for active leads. Restore is for the Archived leads view.
2. Click Archive (or Restore). Confirm in the dialog.

**Task: Delete many contacts**
1. Tick the contacts (or select all matching).
2. Click Bulk delete. Confirm "Delete selected?" with the count shown.

### Rules and limits
- Select all matching sends the current filters and search text and the server finds the matching contacts. The server reads at most 20,000 contacts per bulk action. Larger sets are cut at that number.
- Each bulk action needs at least one contact. Bulk groups also needs at least one group. Set attribute needs an attribute.
- Bulk delete is a soft delete, in chunks of 2,000. Log entry: `bulk_delete` with the IDs.
- Archive: archived contacts leave the main list and are not synced to ElintOm (LMS). Log entries: `bulk_archive` or `bulk_unarchive`.
- Bulk groups: Add skips contacts already in the group. Remove removes the chosen groups. The screen offers only Add and Remove. Log entry: `bulk_tags` with the mode.
- Bulk consent:
  - Opt-in needs a source. Contacts who sent STOP are skipped; only the customer can reverse STOP. The message then shows "N skipped (customer sent STOP)".
  - Opt-out is applied to every selected contact. Pending sends to those contacts are cancelled.
  - Log entry: `bulk_consent` with the source and the count updated.
- Set attribute: the value is checked against the attribute type. A bad value returns the error message and changes nothing. Log entry: `bulk_attribute`.
- Double click: the buttons are not locked while a request runs. Wait for the toast before you click again.

### If something goes wrong
- "Select at least one contact": tick a row first.
- "Contacts and tags are required.": pick at least one group.
- "Choose how these contacts gave WhatsApp consent": pick a source for opt-in.
- "Run database migrations to enable WhatsApp consent.": the consent columns are missing.
- "Choose an attribute.": pick an attribute in the dialog.
- "Permission denied.": you do not have the permission for that button.

---

## Data > Contacts > Duplicates
> **Pre-requisites**
> - Permission `contacts.view`.
> - Contacts must exist with the same mobile number value.

**Where:** `/contacts/duplicates` | **Permission:** `contacts.view` | **Controller:** `Contacts::detectDuplicates`

Lists mobile numbers that are used by more than one contact. The page does not merge contacts. Fix them by editing or deleting the extra contacts.

### What you see on the screen
- Page title: Duplicate Contacts. A card titled "Duplicate mobiles" with a table.
- Table columns: Mobile, Count (number of contacts with that mobile), Names (names joined with " | "), and IDs (each ID links to that contact's profile).
- Rows are sorted by the highest count first.
- The list in the More menu of the Contacts screen shows the same data in a short modal: mobile, count and "records", or "No duplicates found."

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Back | Goes back to the list | Link to `/contacts` |
| ID badges | Opens that contact's profile | Link to `/contacts/{id}` / `contacts.view` |
| Find Duplicate Mobiles (More menu on the list) | Shows the duplicate list in a modal | `GET /contacts/duplicates` (AJAX) / `contacts.view` |

### Step by step
**Task: Clean up duplicates**
1. Open the Duplicates page from More > Find Duplicate Mobiles, or open the page directly.
2. Open each ID in the list.
3. Edit the correct contact, and delete the extra one (see Data > Contacts > Delete).

### Rules and limits
- Duplicates are found by exact match on the stored mobile value. Numbers stored with different formats are not counted here.
- Deleted contacts are not counted. Archived contacts are counted.
- No activity log entry is written by this page.

### If something goes wrong
- "No duplicates found.": nothing shares a mobile value.
- "Permission denied.": you need `contacts.view`.

---

## Data > Contacts > Import
> **Pre-requisites**
> - Permission `contacts.import`.
> - The file must be a CSV or XLSX file. A ZIP is allowed in batch mode.
> - The file must have a header row and at least one data row, and one column mapped to Mobile / Phone.
> - WhatsApp consent source is needed only when the opt-in box is ticked.
> - Customer groups (single mode) can be created on the Customer groups page first.

**Where:** `/contacts/import` (page), `POST /contacts/import/preview`, `POST /contacts/import/commit`, `POST /contacts/import/batch-preview`, `POST /contacts/import/batch-commit` | **Permission:** `contacts.import` | **Controllers:** `Contacts::importCsv`, `Contacts::importPreview`, `Contacts::importCommit`, `Contacts::importBatchPreview`, `Contacts::importBatchCommit` (service: `ContactImportService`)

Adds or updates many contacts from a file. There are two modes: Single file (one file, one optional group) and Batch (ZIP or several files, one customer group per file). The wizard has three steps: upload, mapping (single file) or review (batch), and the result.

### What you see on the screen
**Step 1: Upload**
- Mode switch: Single file (default) and Batch.
- Single file: file picker for CSV or XLSX. The help text reads "Max size: 5 MB - up to 20,000 rows - .csv or .xlsx".
- Batch: drop area for a ZIP or several CSV / XLSX files. Help text: a ZIP with CSV / XLSX files, or several files.
- Batch only: checkbox "Save extra columns (e.g. state, order) as custom fields" (checked).
- Default country code dropdown: "Auto-detect from the number" or a dial code (91 is selected by default).
- Single file only: Customer group dropdown ("No group" or one group).
- Skip duplicate mobiles (checked by default).
- WhatsApp consent box: "Everyone in this file agreed to receive WhatsApp messages from us" (checked by default), with a "How was consent collected?" dropdown (Imported list with recorded consent is selected by default).
- Sample CSV and Sample XLSX download links.
- Buttons: Continue to mapping (single) or Continue (batch), and Cancel.

**Step 2a: Map columns (single file)**
- Title: Map columns to CRM. Shows file name and row count.
- Warning area for a truncated file.
- Table: each file header, a few sample values, and a destination dropdown. Destinations are: Skip column, Name, Mobile / Phone, Country Code, Email, Country, Notes, Customer groups / labels (comma separated), Custom attributes (one for each defined attribute), and new custom attribute columns (created on import).
- Hint text and "Showing up to 5 sample rows for mapping hints."
- Buttons: Import contacts and Back.

**Step 2b: Review files and groups (batch)**
- Summary chips and a table with one row per file: checkbox (select all), group name (editable), rows, column mapping chips, mobile found or not, warning and error.
- A box listing ignored files and the reason (not CSV or XLSX, larger than 5 MB, etc.).
- Buttons: Import N files and Back.

**Step 3: Result**
- Single file: toast with counts, then the page goes to the Contacts list.
- Batch: "Import finished" card with a table per file (new, updated, skipped, errors) and buttons View customer groups and Go to contacts.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Single file / Batch switch | Changes the upload mode | Client only |
| Continue to mapping | Uploads the file and shows the mapping | `POST /contacts/import/preview` / `contacts.import` |
| Import contacts | Imports the mapped rows | `POST /contacts/import/commit` / `contacts.import` |
| Back (mapping) | Goes back to upload | Client only |
| Continue (batch) | Uploads the ZIP or files and shows the review | `POST /contacts/import/batch-preview` / `contacts.import` |
| Import N files | Imports every ticked file into its group | `POST /contacts/import/batch-commit` / `contacts.import` |
| Back (batch review) | Goes back to upload | Client only |
| Cancel | Goes back to the list | Link to `/contacts` |
| Sample CSV / Sample XLSX | Downloads a sample file | `GET /contacts/export?sample=1` (and `&format=xlsx`) / `contacts.export` |
| View customer groups | Opens Customer groups | Link to `/customer-groups` |
| Go to contacts | Opens the list | Link to `/contacts` |

### Step by step
**Task: Import one CSV or XLSX file**
1. Open Contacts and click Import.
2. Keep Single file. Pick a file (5 MB max).
3. Choose the default country code. Choose a customer group if needed.
4. Keep Skip duplicate mobiles if you do not want to change existing contacts.
5. Tick the consent box only if every contact in the file agreed to WhatsApp messages. Choose how the consent was collected.
6. Click Continue to mapping.
7. In the mapping table, set a destination for each column. Map one column to Mobile / Phone (required).
8. Click Import contacts. Read the result message.

**Task: Import a ZIP or several files (one group per file)**
1. Open Import and choose Batch.
2. Choose a ZIP (25 MB max) or select several CSV / XLSX files (50 files max).
3. Click Continue. Check the group name for each file. A group is created for each name if it does not exist.
4. Untick any file you do not want. Choose the default country code and the other options.
5. Click Import N files. Read the result table.

### Rules and limits
- File types: .csv and .xlsx only. A ZIP is allowed in batch mode.
- Size limits:
  - Single file: 5 MB (server and browser check).
  - ZIP: 25 MB. Files inside a ZIP that are larger than 5 MB are ignored.
  - Batch: up to 50 files per run.
- Row limit: 20,000 rows per file. Extra rows are not imported and the message says "Row limit reached (max 20000)."
- A file with no header row gives "File has no header row." A file with only a header gives "File has headers but no data rows."
- Empty rows are skipped.
- The file is staged on the server for the mapping step. The staged file is deleted after commit. If it is gone, the message is "Import file expired. Upload the file again."
- Mobile numbers are checked with the chosen country code. If that code does not fit, the number's own country code is tried.
- Rows with an invalid or empty mobile:
  - Imported without a mobile if they have a valid email or a name. The raw mobile and email go into the notes, and the row is reported as an error.
  - Skipped if they have no mobile, no valid email and no name.
- Skip duplicate mobiles (on):
  - Existing contacts are not overwritten. Only blank email, blank name and empty custom fields are filled from the file.
  - The contact is added to the group of this import.
- Skip duplicate mobiles (off): existing contacts are updated with the file values. Notes from the file are added to the existing notes. Status is kept.
- A deleted contact with the same mobile is restored (deleted and archived marks are cleared).
- Opt-in from the file is applied to new contacts only. Existing contacts keep their current consent.
- A contact who sent STOP is never opted back in by an import.
- If the consent box is off, an automatic WhatsApp opt-in request is sent for new contacts only when the automatic consent request setting is on.
- Source: each imported contact gets the source "External Platform" (or "External Platform - <source from file>") when the file has no source.
- Text starting with =, +, - or @ in the name gets a leading apostrophe.
- Custom attribute values that do not match the attribute type are skipped and reported as errors.
- A column mapped to a new attribute name creates that attribute as a text attribute (Contacts > Attributes).
- Each row is written separately. The import is not one database transaction, so a stop in the middle leaves the rows already written.
- Only the first 20 error lines are kept for the single file result. The batch result shows up to 5 per file.
- Log entry: `import` in module `contacts` with the totals (single and batch).
- Batch group names must be 1 to 100 characters. A file with an empty group name blocks the import with "Enter a group name for every selected file."

### If something goes wrong
- "Please upload a valid CSV or XLSX file." or "Please upload a CSV or XLSX file.": wrong file type or a broken upload.
- "File exceeds 5MB limit.": split the file.
- "No file received.": choose a file first.
- "File has no header row." / "File has headers but no data rows.": fix the file.
- "Map at least one column to Mobile / Phone.": map a column to Mobile / Phone in the mapping table.
- "Upload the file again." or "Import file expired. Upload the file again.": the staged file was removed. Upload again.
- "Choose how WhatsApp consent was collected.": choose a source, or untick the consent box.
- "Group name must be 1-100 characters.": fix the group name for that file.
- "No CSV or XLSX files found. Choose a ZIP with CSV / XLSX files, or select the files.": the ZIP has no supported files.
- "Up to 50 files at a time.": split the batch.
- "ZIP exceeds 25 MB.": split the ZIP.
- Row errors such as "Row N (...): invalid mobile - imported without a mobile": check the number and the country code.
- "Permission denied.": you need `contacts.import`.

---

## Data > Contacts > Export
> **Pre-requisites**
> - Permission `contacts.export`.
> - Filters on the list apply to the export.

**Where:** `/contacts/export` | **Permission:** `contacts.export` | **Controller:** `Contacts::exportCsv` (service: `ContactExportService`, filters: `ContactListFilter`)

Downloads the contacts as a CSV file. The file follows the filters on the Contacts list. There is also a sample download used by the Import page.

### What you see on the screen
- The Export button on the Contacts list downloads a file. The download link includes the current filters (status, group, agent, consent, source, dates, archived, search and attribute filter).
- The downloaded file opens with UTF-8 BOM so Excel shows names in Marathi and Hindi correctly.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Export (list) | Downloads the contacts CSV with the current filters | `GET /contacts/export` / `contacts.export` |
| Sample CSV (import page) | Downloads a sample CSV with one example row | `GET /contacts/export?sample=1` / `contacts.export` |
| Sample XLSX (import page) | Downloads a sample XLSX with one example row | `GET /contacts/export?sample=1&format=xlsx` / `contacts.export` |

### Step by step
**Task: Export the contacts you see**
1. Set the filters on the Contacts list.
2. Click Export.
3. Open the downloaded file. The name is `contacts_YYYYMMDD_HHMMSS.csv`.

### Rules and limits
- Columns, in order: id, name, mobile, email, country, status, groups, birthday, notes.
- If the WhatsApp consent columns exist, these are added: whatsapp_opt_in (Yes, No or Opted out), opt_in_source, opt_in_at and opted_out_at.
- Then: last_message_at and created_at.
- Then one column for each attribute (defined attributes first, then other keys found in the data).
- Values that start with =, @, tab or carriage return, or with + or - that is not a number, get a leading apostrophe (formula injection protection).
- Archived contacts are included only with the Archived leads filter. Deleted contacts are never exported.
- No row limit was found in the export code (not verified for very large lists).
- Sample files are named `contacts_sample.csv` and `contacts_sample.xlsx`. They contain one example row.
- No activity log entry is written by the export.

### If something goes wrong
- "Permission denied.": you need `contacts.export`.
- The file has fewer rows than expected: check the filters on the list before you export.

---

## Data > Contacts > Sync (External platform and ElintOm)
> **Pre-requisites**
> - Permission `contacts.import`.
> - External platform: the WhatsApp provider must be set up. If Meta is the active provider, an External API key must be saved in Settings for the sync to work.
> - ElintOm: the ElintOm POS integration must be on in Settings, with the ElintOm domain URL and the Api3 private key saved.
> - Background sync for ElintOm runs only when a user with `contacts.import` opens the app and the integration is active.

**Where:** `POST /contacts/sync-cheerio` and `POST /contacts/sync-elintom` | **Permission:** `contacts.import` | **Controllers:** `Contacts::syncFromCheerio` (service: `CheerioSyncService`), `Contacts::syncFromElintOm` (service: `ElintOmCustomerSyncService`)

Pulls or pushes contact data with an outside system. Both are started by hand from the More menu on the Contacts list.

### What you see on the screen
- More > Sync External Platform contacts: submits the sync. The button shows "Syncing..." while it runs.
- More > Sync ElintOm Leads: submits the sync through AJAX. The button shows "Syncing..." and the list reloads after it finishes.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Sync External Platform contacts | Pulls the contact directory from the External platform into Contacts | `POST /contacts/sync-cheerio` / `contacts.import` (CSRF checked) |
| Sync ElintOm Leads | Pushes contacts to ElintOm leads, then pulls ElintOm leads into Contacts | `POST /contacts/sync-elintom` / `contacts.import` (CSRF checked on the form) |

### Step by step
**Task: Sync the External platform contacts**
1. Open More on the Contacts list.
2. Click Sync External Platform contacts.
3. Read the message, for example "External contacts: 10 created, 2 updated, 1 skipped."

**Task: Sync ElintOm leads**
1. Open More on the Contacts list.
2. Click Sync ElintOm Leads.
3. Read the message: "ElintOm leads to contacts: N created, N updated. Contacts to ElintOm leads: N created, N updated."

### Rules and limits
**External platform (Cheerio):**
- Matches an existing contact by the mobile number (digits only). Deleted contacts are matched too, and are restored.
- Contacts with an empty mobile are skipped. A mobile that appears twice in the feed is skipped the second time.
- Name: if the feed has no name, the mobile is used.
- Email, status and notes are updated. Status becomes inactive when the feed marks the contact inactive or as stopped. Notes become "External ID: <id>".
- Custom fields from the feed are merged. The contact's existing source is kept unless it is "External Platform" or empty. The feed source is used when the contact has none. Otherwise the source is "External".
- Meta provider: messaging stays on Meta. Contacts come from the External API key. The message then adds "(messaging stays on Meta)".
- The sync is manual only. No schedule or cron for this sync was found in the project command list.

**ElintOm:**
- The integration must be switched on and configured. Otherwise the message is "ElintOm integration is inactive. Turn it on in Settings > ElintOm POS."
- The customer pull is off in the current code. The sync pushes contacts to ElintOm leads and then pulls leads into Contacts.
- New leads create contacts (channel WhatsApp, source "ElintOM"). Existing contacts get only name and email refreshed. Deleted and archived contacts are skipped.
- Log entry: `sync` in module `contacts`, written only when contacts were created or updated.
- Background run: the app runs the ElintOm job when a user with `contacts.import` opens it, at most once every 15 minutes for each client database. The External platform sync is not part of the background run.

### If something goes wrong
- "Set elintom_base_url and elintom_api_private_key in settings." (default message for the ElintOm button): save the ElintOm domain and key in Settings.
- The External platform error text is shown as it comes from the provider (for example a missing API key). Fix the setting and run again.
- Meta note: "To sync contacts, save an External API key in Settings..." means the External API key is missing.
- "Permission denied.": you need `contacts.import`.

---

## Data > Contacts > WhatsApp consent
> **Pre-requisites**
> - Permission `contacts.edit` for every consent action.
> - The consent columns must exist (database migrations).
> - Request opt-in needs the WhatsApp provider working and an approved consent template when the customer is outside the 24-hour window.
> - Automatic opt-in requests (sent on import and create) need the setting for automatic consent requests turned on.

**Where:** `POST /contacts/{id}/consent` (single contact) and `POST /contacts/bulk-consent` (many) | **Permission:** `contacts.edit` | **Controllers:** `Contacts::consent`, `Contacts::bulkConsent` (service: `WhatsAppConsentService`)

Records whether a customer agreed to get WhatsApp messages, and whether they opted out. Campaigns and automations only send to contacts with consent.

### What you see on the screen
- Contact list: the consent badge in the Status and Consent column. Labels: Opted in (green), Opted out (red), Paused (amber), No opt-in (grey). Hover shows the detail.
- Contact profile: the WhatsApp consent panel (see Data > Contacts > Profile).
- Bulk: the WhatsApp Consent modal (see Data > Contacts > Bulk actions).

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Record opt-in (profile) | Records opt-in for the chosen source | `POST /contacts/{id}/consent` with action `opt_in` / `contacts.edit` |
| Request opt-in (profile) | Sends the Agree / Stop opt-in message to the customer | `POST /contacts/{id}/consent` with action `request_opt_in` / `contacts.edit` |
| Opt out (profile) | Records opt-out (asks for confirmation) | `POST /contacts/{id}/consent` with action `opt_out` / `contacts.edit` |
| Clear pause (profile) | Clears the paused state | `POST /contacts/{id}/consent` with action `clear_suppression` / `contacts.edit` |
| Apply Consent (bulk) | Records opt-in or opt-out for many contacts | `POST /contacts/bulk-consent` / `contacts.edit` |
| WhatsApp consent filter (list) | Filters the list by consent | `GET /contacts` / `contacts.view` |

### Step by step
**Task: Record that a customer agreed**
1. Open the contact profile.
2. Choose "How was consent given?" from the list. Choose the source the customer used.
3. Click Record opt-in. The page reloads with the new status.

**Task: Ask a customer to opt in**
1. Open the contact profile and click Request opt-in. Confirm the dialog "Ask for WhatsApp opt-in?".
2. The customer gets one Agree / Stop message. Wait for the reply.

**Task: Record a customer's STOP request (opt-out)**
1. Open the profile and click Opt out. Confirm the dialog.
2. Campaigns, automations and sequences stop for this number.

### Rules and limits
- Opt-in sources (you must pick one when you record opt-in):
  - Direct input / Admin, Website / landing page form, Checkout / booking tick box, In-store / counter (recorded), Customer asked on WhatsApp chat, Customer sent START on WhatsApp, Customer tapped Agree on WhatsApp consent message, Click-to-WhatsApp ad / QR code, Phone call (recorded), Signed paper form, Imported list with recorded consent, API / external system, Other (documented).
- STOP rules:
  - A customer who sent STOP is opted out. Only the customer can opt back in, by sending START on WhatsApp.
  - The operator cannot record opt-in for an opted-out contact. The single action returns the STOP message. The bulk action skips those contacts and reports the count.
  - Opt-out from any source cancels pending sends to that contact.
- Pause: sending to a number can be paused after delivery failures. Clear pause removes the pause. The pause ends by itself after its time.
- Request opt-in is not sent when the contact is blocked or inactive, already opted in, opted out, or paused. It is sent once per contact unless you ask again after the resend period.
- Request opt-in is sent as a button message inside the 24-hour window, otherwise as the approved consent template.
- Log entries: `wa_consent_request` (module `contacts`) for requests. Opt-in and opt-out are logged under module `whatsapp_policy` (`wa_opt_in`, `wa_opt_out`, `wa_opt_in_withdrawn`).
- Bulk consent log entry: `bulk_consent` with source and count.

### If something goes wrong
- "Contact not found.": the contact does not exist.
- "Unknown consent action.": the action is not one of the four listed above.
- "Run database migrations to enable WhatsApp consent.": run the migrations.
- "This customer opted out with STOP. Only they can opt back in by sending START on WhatsApp.": see the STOP rules.
- "Opt-in request not sent: ..." (with the reason, for example already asked, paused, or already opted in): read the reason and act on it.
- "Consent update failed": try again. Check the WhatsApp connection if it repeats.

---

## Data > Contacts > Search
> **Pre-requisites**
> - Permission `contacts.view`.

**Where:** `/contacts/search` | **Permission:** `contacts.view` | **Controller:** `Contacts::search` (model: `ContactModel::search`)

Returns contacts that match a text, as JSON. Other screens use it for quick lookups (which screens use it is not verified here).

### What you see on the screen
- Nothing on this page. It returns data (JSON) to the calling screen.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Search request | Returns matching contacts | `GET /contacts/search?q=...&limit=...` / `contacts.view` |

### Step by step
**Task: Use the search endpoint**
1. Call `GET /contacts/search` with the `q` text and an optional `limit`.
2. Read the `data` list in the JSON response.

### Rules and limits
- `q` searches name, mobile, email and notes.
- `limit` defaults to 20 and is capped between 1 and 100.
- Deleted contacts are not returned. Archived contacts are returned.
- Results are sorted by name, A to Z.
- The response has `success`, `message` and `data` (the contacts).
- No activity log entry is written.

### If something goes wrong
- An empty `data` list: no contact matches the text.
- "Permission denied." (JSON with status 403 for AJAX calls): you need `contacts.view`.

---

> **Rules note: API v1 contacts**
> - The API routes for contacts are in the v1 group (Routes.php, around lines 583 to 589). They use the same permission slugs: `contacts.view` (list and show), `contacts.create` (create), `contacts.edit` (update), `contacts.delete` (delete).
> - The routes `contacts/upsert` and `contacts/bulk-upsert` point to methods `Contacts::upsert` and `Contacts::bulkUpsert` that are not in `Contacts.php`. Where they live was not verified.
> - Keep the same erase and STOP rules when you change any of these routes.



## Data > Customer Groups
> **Pre-requisites**
> - Permission `contacts.view` to see the list and open a group.
> - Permission `contacts.create` to add groups and contacts.
> - Permission `contacts.delete` to delete groups (single and bulk).
> - Permission `contacts.export` to download CSV files.
> - Permission `contacts.edit` to remove a contact from a group.
> - Contacts must exist to add members. A mobile number must have 10 to 15 digits, with country code.
> - No cron job is needed.

**Where:** `/customer-groups` | **Permission:** `contacts.view` (view), `contacts.create` (add), `contacts.delete` (delete), `contacts.export` (export), `contacts.edit` (remove contact) | **Controller:** `CustomerGroups::index`

Customer groups are named lists of contacts. They are stored as tags. Use a group as an audience for campaigns. The group page lists its members. You can also export the groups or their contacts to CSV.

### What you see on the screen
- **Header:**
  - Export button (only with `contacts.export`): downloads a CSV of all groups.
  - Add Group button (only with `contacts.create`): opens the add form.
- **Card "Customer groups":** hint "Use groups as campaign audiences".
- **Bulk bar (only with `contacts.delete`):** hidden until at least one row is checked. Shows the number selected, the text "Apply to selected groups. Contacts in the groups are not deleted.", a Bulk delete button and a Cancel link.
- **Table (25 rows per page):**
  - Checkbox column: selects a row. Header checkbox selects all rows on the page. Shown only with `contacts.delete`.
  - Group: group name.
  - Contacts: number of members that are not deleted. Centred.
  - Added on: creation date and time in the app timezone. Default sort, newest first.
  - Action: View icon, Delete icon (with `contacts.delete`), Download icon (with `contacts.export`).
  - Search box placeholder "Search in groups". Searches the group name.
  - Empty text: "No customer groups yet. Click Add Group to create your first audience list for campaigns."
- **Add Group modal:**
  - Mode: "Create new group" (default) or "Add contact to existing group".
  - Group name: visible in new mode. Counter shows n/30. Required in new mode. 2 to 30 characters.
  - Existing group list: visible in existing mode. All groups, A to Z. Required in existing mode.
  - Contact details (optional in new mode, required mobile in existing mode):
    - Name: max 150 characters.
    - Mobile: placeholder "91XXXXXXXXXX".
    - Email: must be a valid address.
  - Badge shows "Optional" or "Required" and changes with the mode.
  - Title and save button change with the mode: "Add Group" and "Save Group", or "Add Contact to Group" and "Save Contact".
- **Group page (`/customer-groups/{id}`):**
  - Title with group name and count, for example "3 contacts".
  - Header buttons: Back to groups, Download CSV (with `contacts.export`), Create campaign, Add contact (with `contacts.create`).
  - Table of members: Name (link to contact), Mobile, Email, Status badge, Actions (View icon, Remove from group icon with `contacts.edit`). No paging. Shows only members that are not deleted.
  - Empty row: "No contacts in this group yet."

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Export (header) | Downloads `customer_groups_YYYYmmdd_HHMMSS.csv` with all groups | `GET /customer-groups/export`, `contacts.export` |
| Add Group (header) | Opens the Add Group modal | `contacts.create` (button hidden without it) |
| Save Group / Save Contact (modal) | Creates the group, or the contact and group link. Page reloads | `POST /customer-groups`, `contacts.create` |
| Cancel (modal) | Closes the modal | None |
| Header checkbox | Selects or clears all rows on the page | None (client only) |
| Row checkbox | Selects one group | None (client only) |
| Bulk delete | Asks to confirm, then deletes the selected groups | `POST /customer-groups/bulk-delete`, `contacts.delete` |
| Cancel (bulk bar) | Clears all selections | None |
| View (row, eye icon) | Opens the group page | `GET /customer-groups/{id}`, `contacts.view` |
| Delete (row, trash icon) | Asks to confirm "Delete?", then deletes the group | `POST /customer-groups/{id}/delete`, `contacts.delete` |
| Download (row, download icon) | Downloads CSV of that group's members | `GET /customer-groups/{id}/export`, `contacts.export` |
| Table data load | Loads rows for the table | `GET /customer-groups/data`, `contacts.view` |
| Group page: Back to groups | Opens the list | `GET /customer-groups`, `contacts.view` |
| Group page: Download CSV | Downloads that group's members | `GET /customer-groups/{id}/export`, `contacts.export` |
| Group page: Create campaign | Opens a new campaign. The view has no permission check | `/campaigns/create` |
| Group page: Add contact | Opens the list page with the Add modal in existing mode, group preselected | `/customer-groups?add=1&group_id={id}`, `contacts.create` |
| Group page: contact name link | Opens the contact | `/contacts/{id}` |
| Group page: View (eye) | Opens the contact | `/contacts/{id}` |
| Group page: Remove from group (user-minus icon) | Asks to confirm "Remove from group?", then removes the contact from this group. The contact is kept | `POST /customer-groups/{group}/contacts/{contact}/remove`, `contacts.edit` |

Confirm dialogs: Remove uses title "Remove from group?", text "This contact will stay in All Contacts, but leave this group.", button "Remove". Delete row uses title "Delete?" and text "This cannot be undone.". Bulk delete asks "Delete selected groups?" with a "Delete" button.

The Create group route `POST /customer-groups/create` (permission `contacts.create`) exists. No button on this screen calls it.

### Step by step
**Task: Create a group only**
1. Click Add Group. Keep "Create new group" selected.
2. Type the group name (2 to 30 characters).
3. Leave Name, Mobile and Email empty.
4. Click Save Group. The toast says "Customer group "name" created successfully." The page reloads.

**Task: Create a group and add a contact**
1. Click Add Group. Keep "Create new group" selected.
2. Type the group name.
3. Type a Mobile with country code. Optionally type Name and Email.
4. Click Save Group.
5. If the mobile is new, a contact is created and added. The toast says "Contact saved and added to the group."
6. If the mobile already exists, the contact is added to the group. Name and Email are filled only if they are empty on that contact.

**Task: Add a contact to an existing group**
1. Click Add Group. Choose "Add contact to existing group".
2. Pick the group in the list. Type the Mobile (required). Optionally type Name and Email.
3. Click Save Contact.
4. If the contact was added, the page reloads.
5. If the contact is already in the group, a warning toast shows and the message appears under the Mobile field. The modal stays open.

**Task: Add a contact from the group page**
1. Open the group (View icon on the list).
2. Click Add contact. The Add modal opens in existing mode with this group selected.

**Task: View group members**
1. Click the View icon on the group row.
2. Read the member list. Click a name to open the contact.

**Task: Remove a contact from a group**
1. Open the group page.
2. Click the Remove from group icon on the contact row.
3. Click Remove in the dialog. The row fades out. The contact stays in All Contacts.

**Task: Delete one group**
1. Click the trash icon on the group row.
2. Confirm. The row is removed. The contacts in the group are not deleted.

**Task: Delete several groups**
1. Tick the groups. The bulk bar appears.
2. Click Bulk delete and confirm "Delete". The table reloads. The message shows how many groups were deleted.

**Task: Export**
1. To export all groups, click Export in the header. The file has one row per group.
2. To export one group, click the Download icon on the row, or Download CSV on the group page. The file has one row per contact.

### Rules and limits
- Group name: required in new mode. 2 to 30 characters. Checked on the screen and on the server.
- Group name reuse: the Add Group form uses the store route. If a group with the same name exists, the existing group is reused. No error is shown. The success message still says "created".
- The create route `POST /customer-groups/create` refuses a duplicate name with "A group with this name already exists."
- Mobile:
  - In existing mode it is required.
  - In new mode it is optional. If given, it must be 10 to 15 digits after removing symbols.
  - The server also checks the number with `validate_phone_with_country`. The form does not send a country code. The default country used by that helper was not verified.
  - A new contact gets channel `whatsapp`, status `active`, and country from the validated number (default India).
- Name: max 150 characters. Email: must be a valid address, if filled.
- Existing contacts keep their Name and Email. They are filled only when the field is empty. They are never overwritten.
- A contact already in the group is not added twice.
- Automations: a new contact fires `contact_created` and `tag_added`. An existing contact that is added fires `tag_added`. Automation errors are only logged.
- Counts and member lists ignore contacts with a deleted date.
- Delete removes the group row (hard delete, no soft delete). Whether the database also removes the links in `contact_tags` was not verified.
- Remove from group only removes the link. The contact is kept.
- Bulk delete needs at least one selected group. The message reports how many were deleted.
- Export:
  - All groups CSV columns: group, contacts, added_on.
  - One group CSV columns: name, mobile, email, status, created_at.
  - Values pass through `ContactExportService::safeCell`, which protects against spreadsheet formula injection.
  - Export of a missing group redirects back with "Customer group not found."
- Save buttons are disabled while the request runs.
- Activity log entries (module `customer_groups`):
  - `create`: "Customer group created" (group only).
  - `create`: "Contact created and added to customer group".
  - `update`: "Contact added to customer group", or "Contact already in customer group".
  - `update`: "Contact removed from customer group".
  - `delete`: "Customer group deleted".
  - `bulk_delete`: "Customer groups bulk deleted".
  - `export`: "Exported customer group: name" or "Exported customer groups list".
- AJAX or `?json=1` on `GET /customer-groups` returns the groups with a `q` search. The page does not use it.
- The API v1 routes for customer groups are not covered here.

### If something goes wrong
- "Group name is required." / "Group name must be at least 2 characters." / "Group name must be 30 characters or less.": fix the name.
- "Select an existing customer group.": choose a group in the list.
- "Mobile number is required.": existing mode needs a mobile.
- "Enter a valid mobile number (10-15 digits, with country code).": check the number and add the country code.
- "Enter a valid email address.": fix the email.
- "Name must be 150 characters or less.": shorten the name.
- "This mobile number already exists (...). Contact has been added to this group.": information only. The contact was added.
- "This mobile number already exists (...) and is already in this group.": nothing to do. The modal stays open. Change the number or close the modal.
- "Customer group not found." (404 or redirect): the group was deleted. Reload the list.
- "Contact not found." (404): the contact was deleted. Reload the group page.
- "Unable to create contact." or "Unable to update contact.": the form shows the validation errors from the model.
- "Select at least one group": tick at least one row before Bulk delete.
- "Remove failed": try again. The contact may already be removed. Reload the page.
- "Could not save" or "Unable to save customer group": network or server error. Try again and check the application log.



## Data > Custom Attributes
> **Pre-requisites**
> - Permission `contacts.view` to see the page.
> - Permission `contacts.edit` to add, edit, delete attributes and to save the ElintOm mapping.
> - Table `contact_attributes` must exist. If not, run `php spark migrate`. The page shows a warning and the Add button stays hidden.
> - ElintOm mapping card appears only when the ElintOm base URL and private key are set in Settings > ElintOm.
> - Sending data to ElintOm also needs ElintOm sync enabled (the sync must be active, see `ElintOmCustomerSyncService::isActive`).
> - No cron job is needed for this page.

**Where:** `/attributes` | **Permission:** `contacts.view` (view), `contacts.edit` (add, edit, delete, ElintOm mapping) | **Controller:** `Attributes::index`

Attributes are extra fields on a contact, for example City or Lead type. Each one has a key, a label, a type and optional dropdown options or a default value. Values are saved on each contact. You can also choose which ElintOm lead column each attribute is sent to.

### What you see on the screen
- **Header:** Add attribute button (only with `contacts.edit` and when the table exists).
- **Warning (only when the table is missing):** "Attributes table is missing. Run php spark migrate to enable this page."
- **Card "Contact attributes":**
  - Hint: used in contact profiles, inbox, filters, workflows (`{{key}}`) and imports.
  - Table columns:
    - Label (bold). Default sort A to Z.
    - Key (code font). Used in messages as `{{key}}`.
    - Type (badge): Text, Number, Date, Dropdown or Yes / No.
    - Options / default: dropdown options separated by commas, and "Default: value" when set.
    - Contacts: how many contacts have a value. Number is a link. Shows 0 when none.
    - Used in: badges for workflows, keywords and campaigns that use this key. Dash when none.
    - Action (edit and delete icons): only with `contacts.edit`.
  - Empty text: "No attributes yet. Add one (e.g. City as a dropdown) so agents and workflows save clean, typed values."
- **Card "Found on contacts - not added yet":** shown only when some contact has a key that is not defined. Each badge shows the key, a link to the contacts that have it, and an Add button (with `contacts.edit`). Up to 20,000 contacts are scanned for this list.
- **Card "ElintOm lead mapping":** shown only when ElintOm is configured and the table exists.
  - Table: Attribute (label and key) and ElintOm lead column (a select). The first option is "not sent".
  - Save mapping button and a message next to it.
  - The `source` attribute is not in this table.
  - Warnings: "Could not load ElintOm lead columns. Check the ElintOm URL and key in Settings > ElintOm." or "No attributes to map yet. Add an attribute first."
- **Add or Edit modal (only with `contacts.edit`):**
  - Label: required. Max 100 characters.
  - Key: required. Letters, numbers and `_`, starting with a letter. Max 50 characters. Locked on edit.
  - Type: Text, Number, Date, Dropdown or Yes / No.
  - Dropdown options: shown only for Dropdown. One option per line.
  - Default value: optional. Max 255 characters on the form.
  - Buttons: Cancel, Save.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Add attribute (header) | Opens an empty form | `contacts.edit` (button hidden without it) |
| Edit (row, pencil) | Opens the form filled with the row. Key is read only | `POST /attributes/{id}`, `contacts.edit` |
| Delete (row, trash) | Asks to confirm, then deletes the definition. Contact values are kept | `POST /attributes/{id}/delete`, `contacts.edit` |
| Contacts count link | Opens the contacts list filtered to contacts that have a value for this key | `/contacts?attr_key={key}&attr_op=not_empty` (the contacts page checks its own permission) |
| Used in badge (workflow) | Opens the workflow builder | `/automations/{id}/builder` |
| Used in badge (keyword) | Opens the keyword editor | `/keywords/{id}/edit` |
| Used in badge (campaign) | Opens the campaign | `/campaigns/{id}` |
| Add (Found on contacts card) | Opens the Add form with Key, Label and Type = Text filled in | Save goes to `POST /attributes`, `contacts.edit` |
| Found card: count link | Opens the contacts list filtered to contacts that have this key | `/contacts?attr_key={key}&attr_op=not_empty` |
| Save (modal, new) | Creates the attribute. Page reloads | `POST /attributes`, `contacts.edit` |
| Save (modal, edit) | Updates the attribute. Page reloads | `POST /attributes/{id}`, `contacts.edit` |
| Cancel (modal) | Closes the modal | None |
| ElintOm lead column select | Chooses the ElintOm column for an attribute. Disabled without `contacts.edit` | None until saved |
| Save mapping | Saves the ElintOm mapping. Message shows below the button. No reload | `POST /attributes/elintom-mapping`, `contacts.edit` |
| Table data load | Loads the rows for the table | `GET /attributes/data`, `contacts.view` |

Delete confirm: title is 'Delete "Label"?'. Text says the values are kept. If the key is used in workflows, keywords or campaigns, the text also says how many and that they lose type checks. Button "Yes, delete".

### Step by step
**Task: Add a Text or Number attribute**
1. Click Add attribute.
2. Type the Label, for example `City`. The Key is filled in automatically, for example `city`. You can change it before saving.
3. Choose the Type (Text or Number).
4. Optional: type a Default value.
5. Click Save. The toast says "Attribute added." The page reloads.

**Task: Add a Dropdown attribute**
1. Click Add attribute. Type the Label and Key.
2. Choose Dropdown. The Dropdown options box appears.
3. Type one option per line, for example Pune, Mumbai, Nashik. At least one option is required.
4. Optional: type a Default value. It must be one of the options.
5. Click Save.

**Task: Add an attribute that is already on contacts**
1. Look at the card "Found on contacts - not added yet".
2. Click Add next to the key. Check the Label and Type.
3. Click Save.

**Task: Edit an attribute**
1. Click the pencil on the row. The Key is locked.
2. Change the Label, Type, options or default.
3. Click Save. The toast says "Attribute updated." Values already saved on contacts are not changed.

**Task: Delete an attribute**
1. Click the trash icon. Read the warning text.
2. Click "Yes, delete". The toast says "Attribute deleted. Values already saved on contacts are kept."

**Task: Map attributes to ElintOm**
1. Open the card "ElintOm lead mapping". If it is missing, set the ElintOm URL and private key in Settings > ElintOm first.
2. For each attribute, choose the ElintOm lead column. Choose "not sent" to skip it.
3. Click Save mapping. The message "ElintOm lead mapping saved." appears under the button.

### Rules and limits
- Key rules (server):
  - Starts with a letter. Only letters, numbers and `_`. Max 50 characters.
  - Cannot be changed after creation.
  - Must be unique.
  - The built-in contact fields are refused: name, mobile, email, country, notes, status, birthday. Message: the field is a built-in contact field, no need to add it.
- Label: max 100 characters. If empty, the label is made from the key (underscores become spaces, words capitalised).
- Key suggestion on the form: the label is made lower case, non-letters become `_`, and a leading digit gets `a_` in front. It stops once you type in the Key field.
- Type rules when a value is saved or a default is set:
  - Text: max 1000 characters.
  - Number: spaces and commas are removed. Must be numeric. Saved as a plain number.
  - Date: accepts 2026-09-30, 30-09-2026, 30/09/2026, 30.09.2026, 2026/09/30, 30 Sep 2026, Sep 30, 2026 and 30 Sep 2026 style forms. Saved as Y-m-d.
  - Yes / No: yes, y, true, 1, ho, haan, ha are saved as "Yes". no, n, false, 0, nahi, nako are saved as "No". Other text is refused.
  - Dropdown: at least one option. Options are trimmed, duplicates removed, max 100 characters each. A value matches an option ignoring case and is saved as the option text.
- The default value is checked with the same rules on save. Empty means no default. The form help says the default fills new contacts that have no value. The code that applies it was not verified.
- Editing type or options does not check or change existing contact values. Only the definition is saved.
- Delete removes the definition row (hard delete). Contact values stay. The key then appears in "Found on contacts - not added yet" if contacts still have it.
- Usage count: contacts that are not deleted and have a non-empty value for the key.
- Key `source`:
  - Created automatically when the definitions are loaded, if it is missing.
  - Not shown in the ElintOm mapping table.
  - Sent to ElintOm as the lead source. The contact's source value is used, or "Outreach" when empty.
  - Deleting it is not blocked by the code. It comes back on the next page load.
- ElintOm mapping:
  - Saved as the setting `elintom_lead_mapping`.
  - Keys must match the key rule. Column names must be letters, numbers and `_` only. Empty means not sent.
  - Sent when a contact is saved (if ElintOm sync is active, the contact did not come from ElintOm, is not archived, and its mobile is not all zeros).
  - Also sent in the full ElintOm sync.
  - Only non-empty values are sent.
- Activity log entries (module `attributes`):
  - Save (new or edit): "Attribute KEY saved", action `create` or `update`.
  - Delete: "Attribute deleted", action `delete`.
  - Mapping: "ElintOm lead mapping saved", action `update`.
- The Save button is disabled while the request runs.
- AJAX or `?json=1` on `GET /attributes` returns the attributes and types. The page does not use it.

### If something goes wrong
- "Attributes table is missing. Run php spark migrate to enable this page.": run the migration.
- "Attribute key must start with a letter and use only letters, numbers and _ (max 50).": fix the key.
- "KEY is a built-in contact field, no need to add it.": use the built-in field on the contact instead.
- "Attribute KEY already exists.": choose another key, or edit the existing one.
- "Label is too long (max 100 characters).": shorten the label.
- "Choose a valid type: text, number, date, dropdown, boolean.": pick a type from the list.
- "Add at least one dropdown option (one per line).": type at least one option.
- "Default value: Enter a number.", "Default value: Enter a date like 2026-09-30 or 30/09/2026.", "Default value: Answer Yes or No.", or "Default value: Choose one of: ...": fix the default value so it matches the type.
- "Attribute not found." (404): the attribute was deleted. Reload the page.
- "ElintOm URL and private key are not set." (422 on mapping save): set them in Settings > ElintOm.
- "Could not load ElintOm lead columns. Check the ElintOm URL and key in Settings > ElintOm.": check the ElintOm settings. The lead column list comes from ElintOm and times out after 8 seconds.
- "Request failed." under Save mapping: network error. Try again.
- ElintOm does not get the value: check that the mapping is saved, that the attribute has a column, and that ElintOm sync is enabled. Contacts that came from ElintOm are not sent again.



## Data > Smart Forms
> **Pre-requisites**
> - Permission `contacts.view` to open the list and the edit page (the sidebar item Data > Contacts > Smart Forms is shown only with `contacts.view`).
> - Google reCAPTCHA keys saved on this screen (site key and secret key). Without them no public form can be submitted.
> - To run a workflow on each reply: an automation with the trigger New form response (`form_response`). Not needed for the form to save data.
> - Contact consent columns in the client database, if you want WhatsApp opt-in to be recorded (the code skips opt-in when the columns are missing).
**Where:** `/smart-forms` | **Permission:** `contacts.view` (list, edit page), `contacts.create` (new, save new), `contacts.edit` (save captcha, save changes), `contacts.delete` (delete) | **Controller:** `SmartForms::index`
Smart Forms are shareable lead forms. You build a form, share its public link, and each submit creates or updates a contact and stores the answers as a response.
### What you see on the screen
- Page hint: the text says a shared link saves the mobile as a contact and runs any New form response workflow, that the form does not record WhatsApp opt-in (see the discrepancy note under Rules and limits), and that every public form asks visitors to tick Google's "I'm not a robot" box.
- Card **Google reCAPTCHA**: a short note with a link to the Google reCAPTCHA admin page (add the site as localhost), a **Site key** field, a **Secret key** password field (shows "Saved. Paste a new key to replace it." when a secret is already saved), the **Save captcha** button, and the text "Checkbox is on." when both keys are saved.
- Card **Smart Forms**: a table with columns Name, Link (the slug, opens the public form in a new tab), Status, Responses (count of all responses) and an Edit button per row. When there are no forms the card shows "No forms yet.". The table is server-side (DataTables) and sorted by Name ascending.
- Header button **New form** (shown only with `contacts.create`).
- Editor page (New form or Edit form), with a **Back** button in the header:
  - Name (required, max 120 characters).
  - Link slug (max 80 characters; placeholder "auto from name").
  - Status: Active or Paused.
  - Thank-you message (max 255 characters; default "Thank you. We have received your details.").
  - Fields list: one row per field with Label (required), Type (Name, Mobile, Email or Text), Key, and a Required checkbox.
  - **Add field** button and **Save** button.
  - Delete button (only with `contacts.delete`, and only on an existing form).
  - Card **Share** (only on an existing form): read-only Public link field and a read-only Embed box with an iframe snippet (width 100%, height 640).
  - Card **Recent responses** (only when the form has responses): the last 20 responses with When, Contact (link to the contact as #id) and Answers (the stored JSON text).
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| New form (header) | Opens the empty editor | GET `/smart-forms/create` / `contacts.create` |
| Save captcha | Saves the site key and secret key. Site key is required. The secret is required only when no secret is saved yet. | POST `/smart-forms/captcha` (CSRF) / `contacts.edit` |
| Edit (row) | Opens the editor for that form | GET `/smart-forms/{id}/edit` / `contacts.view` |
| Link (row, slug) | Opens the public form in a new tab | Public `/f/{slug}` |
| Add field | Adds one blank field row in the browser (not saved until you click Save). The new row defaults to type Text. | None (page only) |
| Save (new form) | Creates the form | POST `/smart-forms` (CSRF) / `contacts.create` |
| Save (existing form) | Saves name, slug, status, message and fields | POST `/smart-forms/{id}` (CSRF) / `contacts.edit` |
| Delete | Deletes the form and all its responses. Contacts are kept. Browser asks "Delete this form?" first. | POST `/smart-forms/{id}/delete` (CSRF) / `contacts.delete` |
| Back | Returns to the list | GET `/smart-forms` |
| Public link field, Embed box | Read-only. There is no copy button in the code. Select the text and copy it. | None |
| Responses contact link (#id) | Opens the contact | GET `/contacts/{id}` |
### Step by step
**Task: Save the reCAPTCHA keys (once per client)**
1. Open Data > Smart Forms.
2. Paste the **Site key** and the **Secret key** from Google reCAPTCHA (checkbox type, reCAPTCHA v2).
3. Click **Save captcha**.
4. Check that the text "Checkbox is on." appears.
**Task: Create a form**
1. Click **New form**.
2. Enter a **Name**. Optionally enter a **Link slug**. If you leave it blank, the slug is made from the name.
3. Set **Status** to Active. Optionally change the **Thank-you message**.
4. Click **Add field** for each extra question. Enter the **Label**, pick the **Type**, enter a **Key** for Text fields, and tick **Required** if needed.
5. Click **Save**. The page opens the edit screen with the message "Form created. Share the link below."
**Task: Share the form**
1. Open the form with **Edit**.
2. Copy the **Public link** field, or copy the **Embed** snippet for a web page.
**Task: Edit a form**
1. Open the form with **Edit**, change the fields, and click **Save**. The message "Form saved." appears.
**Task: Pause a form**
1. Set **Status** to Paused and click **Save**. The public link stops accepting submits (see Rules and limits).
**Task: Read responses**
1. Open the form with **Edit**. Scroll to **Recent responses** (last 20 only). Open the contact with the #id link for the full record.
**Task: Delete a form**
1. Open the form with **Edit**, click **Delete**, and confirm. The form and its responses are removed. Contacts stay.
### Rules and limits
- Form name: required, max 120 characters (server rejects longer names).
- Slug: the code lowercases the text, changes every character that is not a-z or 0-9 into "-", trims "-", cuts it to 70 characters, and uses "form" when it is empty. If the slug is taken, it adds "-2", "-3" and so on (up to 50 tries, then a random suffix). The slug is unique in the database.
- Status: only the value "paused" pauses the form. Any other value saves as Active.
- Thank-you message: max 255 characters. Empty saves the default "Thank you. We have received your details.".
- Fields: max 12 fields per form. Extra rows are dropped. A row with a duplicate key is skipped. A Mobile field is always added as the first field and is always required when no Mobile field is set.
- Field keys: lowercase, only a-z, 0-9 and underscore. Name, Mobile and Email types always use the keys name, mobile and email. Label max 80 characters. A Text field with an empty key is skipped silently. The Key placeholder says "auto", but the code does not create a key for Text fields.
- Field types: Name (saved to the contact name), Mobile (validated with the country code, saved as the contact mobile), Email (validated as an email address, saved to the contact email), Text (saved to the contact custom fields, max 500 characters per value).
- There is no button to remove a field row in the editor.
- Public submit is blocked when the form is Paused ("This form is not accepting responses.").
- Public submit is blocked when reCAPTCHA is not saved ("This form is not accepting responses yet.").
- Every public submit needs a valid reCAPTCHA token, checked on the server with Google.
- Rate limit on the public POST: 20 submits per 600 seconds per visitor IP and per form. Above that the server returns HTTP 429.
- Contacts: the mobile is the match key. If a contact with that mobile exists (including a deleted one), the contact is updated and restored. Name, email and country are updated only when the visitor sent them. Text answers are merged into the contact custom fields. If no contact exists, a new contact is created with channel whatsapp, status active, name (or the mobile when no name was sent), email, country and custom fields.
- Responses: each valid submit adds one row to the form responses with the answers as JSON. The code has no duplicate check, so a repeated submit adds another response row.
- WhatsApp opt-in: after saving the contact, the code calls the consent service with source smart_form. It never overrides an opt-out (STOP). It skips when the contact already has the marketing opt-in.
- Workflows: after saving, the code fires the trigger form_response with the answers. For a new contact it also fires contact_created. Errors in these workflows are logged and do not fail the submit.
- Save and delete of a form are checked by the permission of each route (see the table). Delete removes responses of that form only.
- Activity log entries (module `smart_forms`): `create` "Smart form created", `update` "Smart form updated", `delete` "Smart form deleted", `update` "Google reCAPTCHA keys saved", and `create` "Smart form response received" for each public submit (with form_id and contact_id).
- Discrepancy: the page hint says the form does not record WhatsApp opt-in, but the code does call optInIfMissing with source smart_form (see the rule above). Check the hint text with the team before you rely on it.
- Not verified: how the captcha secret is stored (the code calls the settings service; the encrypt flag is not checked here); whether the Delete confirm works without the page JavaScript.
### If something goes wrong
- "Paste both the reCAPTCHA site key and secret key." - the site key is empty, or the secret key is empty and no secret is saved. Enter both and save again.
- "Form name is required (max 120 characters)." - enter a name of 120 characters or less.
- "Form not found." (on Save or in the editor) - the form was deleted in another tab. Open the list again.
- "Could not save the form." - the database insert failed. Try again. If it keeps failing, check the server log.
- "This form cannot be submitted until Google reCAPTCHA is saved in Smart Forms." (visitor page) - save the reCAPTCHA keys on the Smart Forms screen.
- The visitor sees "This form is paused." - the form Status is Paused. Set it to Active.
- "This link is not valid." with "This form does not exist." - the slug does not match any form. Copy the link again from the Share card.
- A visitor sees "Too many requests. Please try again later." (HTTP 429) - the same IP sent more than 20 submits to the same form in 10 minutes. Wait for the time in the Retry-After header (600 seconds).
- "Could not submit the form. Try again." - an unexpected server error happened during the submit. The error is in the server log ("Smart form submit failed").
- "Could not save this contact." - the contact insert failed. Try again.
- "Please confirm you are not a robot." or "Could not verify the captcha. Try again." - the visitor did not tick the checkbox, or Google could not be reached within 8 seconds. Tick the box and submit again.
- "<Field label> is required." or "Enter a valid email address." - fix the field shown and submit again. The phone field shows its own message from the phone check (text not verified).
- Visitor's typed answers are empty after an error - the code does not send the typed values back to the form after a public error. The visitor must enter them again (code reading, not tested in the browser).

## Not in sidebar > Smart Form public link
> **Pre-requisites**
> - The form exists and its Status is Active.
> - Google reCAPTCHA site key and secret key are saved on the Smart Forms screen.
> - The public form link was copied from the Share card of that form.
**Where:** `/f/<slug>` | **Permission:** Public (no login) | **Controller:** `SmartForms::showPublic` (GET), `SmartForms::submitPublic` (POST)
This is the page a visitor opens to fill in a Smart Form. It is public and needs no login. The link can include `?t=<client key>` on hosts other than localhost, so the right client database is used.
### What you see on the screen
- Page title: the form name. Browser tab title is the same.
- Thank-you or error alert at the top (green for success, red for an error).
- The form fields, in the order set in the editor. Each field shows its Label. Mobile shows a country code dropdown (default +91 IN) and a number box with a digit hint that turns green (valid) or red (wrong length).
- Google reCAPTCHA checkbox ("I'm not a robot").
- **Submit** button (full width, green).
- When reCAPTCHA is not saved: a warning in place of the checkbox and the Submit button.
- When the form is paused: the text "This form is paused." (no fields).
- When the link is wrong: the text "This link is not valid." and the alert "This form does not exist.".
- After a successful submit: the green alert with the Thank-you message, and the form is hidden.
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Submit | Sends the answers, checks the captcha, saves the contact and the response | POST `/f/{slug}` (rate limit 20 per 600 s) / Public |
| Country code dropdown | Picks the dial code for the mobile. Changing it re-checks the number length. | None (page only) |
| Mobile number box | Live check of the digit count for the chosen country. A leading dial code is removed when it fits the length. | None (page only) |
| reCAPTCHA checkbox | Google verification token sent with the form | Google (external) |
### Step by step
1. Open the form link.
2. Fill in each field. For Mobile, choose the country code and enter the number without the country code if possible.
3. Tick "I'm not a robot" and complete the Google check.
4. Click **Submit**.
5. Read the message. On success the Thank-you message shows and the form is hidden.
### Rules and limits
- Mobile is always required. The country code is required by the page (the select has the required attribute).
- Mobile check: digits must be within the min and max digits for the chosen country (from the country list; default 10 to 10 for India when the list is empty). The server checks the number again with the phone validation helper.
- Required fields: a required Text, Name or Email field must not be empty.
- Email fields must be a valid email address (server check).
- Text values: max 500 characters. Name: max 150 characters. Email: max 191 characters.
- Captcha: the token is checked with Google (siteverify, 8-second timeout). The page JavaScript also blocks the submit when the box is not ticked.
- Submit is blocked when the form is Paused or when reCAPTCHA is not saved.
- Rate limit: 20 POST requests per 600 seconds per visitor IP and per form link. The response is JSON (HTTP 429) with "Too many requests. Please try again later.".
- The public POST route has the rate limit filter only (no CSRF filter in the route). The form still sends the CSRF field.
- The page has no double-click guard in the code. Each accepted POST adds a response row (see Smart Forms rules).
- What gets saved: a contact (new or matched by mobile), one response row with the answers, and the WhatsApp opt-in with source smart_form (see Smart Forms rules). Captcha token and country code are not saved as answers.
- Workflows: trigger form_response, and contact_created for a new contact.
- Activity log: `create` in module `smart_forms`, "Smart form response received".
- Tenant: the `t` value (from `?t=` or the hidden field) selects the client database. Without it the session tenant is used.
### If something goes wrong
- "This form does not exist." - the slug is wrong or the form was deleted. Copy the link again.
- "This form is paused." - set Status to Active on the editor screen.
- "This form cannot be submitted until Google reCAPTCHA is saved in Smart Forms." - an admin must save the site and secret keys.
- "This form is not accepting responses yet." (after submit) - reCAPTCHA keys are missing on the server.
- "This form is not accepting responses." (after submit) - the form was paused after the page loaded.
- "Please confirm you are not a robot." - tick the checkbox and submit again.
- "Could not verify the captcha. Try again." - Google did not answer in time. Try again.
- "Too many requests. Please try again later." - wait 10 minutes (Retry-After 600).
- "<Label> is required.", "Enter a valid email address.", or the phone message - fix the field and submit again. Typed values are not kept after an error (see Smart Forms).
- "Could not submit the form. Try again." - an unexpected error. Try again. The server log has the detail.
- "Could not save this contact." - try again.



## Menu group not verified > Knowledge Base
> **Pre-requisites**
> - Permission `ai.use` (every action on this screen uses it).
> - AI Bot and Copilot set up in Settings > AI Bot & Copilot, and AI switched on. The screen shows a warning when AI is off, and then the entries are not used.
> - No cron job is needed. Entries are read when an AI reply or AI suggestion is made.
**Where:** `/knowledge-base` | **Permission:** `ai.use` | **Controller:** `KnowledgeBaseEntries::index`
The Knowledge Base is a list of business facts and FAQ answers (for example prices, delivery and return rules). The AI bot and the AI Suggest button in the inbox use the matching entries when they write a reply.
> **Menu:** no sidebar item was found in the layout code. The page is opened by its URL, or from the link in Settings > AI Bot & Copilot (the text "Knowledge base" under the AI prompt box). The menu group name for the screen is not verified.
### What you see on the screen
- Header button **Add entry** (`data-crud-new`).
- Card title **Knowledge base**, with the note "The AI bot and the inbox "AI Suggest" button answer from these entries".
- Warning box "AI is switched off. Turn it on in Settings > AI Bot & Copilot for these entries to be used." (only when AI is off).
- Table with columns:
  - Title (bold).
  - Answer (one line, cut with dots; the full text shows on hover).
  - Status: green badge Active, or grey badge Inactive.
  - Updated (last update time).
  - Action: Edit (pencil) and Delete (trash) buttons.
- Table is server-side (DataTables), sorted by Updated, newest first.
- Empty table text: "No entries yet. Add your prices, timings, delivery and return policy so the AI can answer from them."
- Add or edit dialog (title "Add entry" or "Edit entry"):
  - Title (required, max 191 characters; placeholder example "What are your delivery charges?").
  - Answer / details (required, max 4000 characters; help text: write facts, not instructions, and use the words customers use, in any language).
  - Status: Active or Inactive.
  - Cancel and Save buttons.
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Add entry (header) | Opens an empty Add entry dialog. Status is Active by default. | Page `/knowledge-base` / `ai.use`; save is POST `/knowledge-base` (CSRF) |
| Edit (row, pencil) | Opens the dialog filled with that entry | Save is POST `/knowledge-base/{id}` (CSRF) / `ai.use` |
| Delete (row, trash) | Asks "Delete "<title>"?" with the text "This cannot be undone." and the button "Yes, delete". Then deletes the entry. | POST `/knowledge-base/{id}/delete` (CSRF) / `ai.use` |
| Save (dialog) | Saves the new or changed entry, then the page reloads | As above |
| Cancel (dialog) | Closes the dialog without saving | None |
| Search, paging, sorting | Table features from the shared table component. The server searches Title and Answer. | GET `/knowledge-base/data` / `ai.use` |
There is no bulk action on this screen.
### Step by step
**Task: Add an entry**
1. Click **Add entry**.
2. Enter the **Title** (the customer question, for example "What are your delivery charges?").
3. Enter the **Answer / details** (the facts, for example the delivery charge and delivery time).
4. Keep **Status** on Active.
5. Click **Save**. The message "Entry added." appears and the page reloads.
**Task: Change an entry**
1. Click the pencil icon on the row.
2. Change the Title, the Answer or the Status.
3. Click **Save**. The message "Entry updated." appears and the page reloads.
**Task: Turn an entry off without deleting it**

1. Click the pencil icon, set **Status** to Inactive, and click **Save**. Inactive entries are not used by the AI.

**Task: Delete an entry**
1. Click the trash icon on the row.
2. Click **Yes, delete**. The message "Entry deleted." appears and the page reloads (the row is removed).
### Rules and limits
- Title: required after trimming. Longer than 191 characters is cut to 191 characters on save.
- Answer: required after trimming. Max 4000 characters. Longer text is refused with "The answer is too long. Keep it under 4000 characters."
- Status: only the value 0 saves as Inactive. Any other value saves as Active.
- Edit or update of a missing entry returns "Entry not found." (HTTP 404).
- Delete of a missing entry returns "Entry not found." (HTTP 404).
- There is no limit on the number of entries on this screen.
- How the AI uses the entries (from the code of the library, not a setting on this screen):
  - Only Active entries are used.
  - The newest 300 active entries are scanned. Older active entries are not scanned.
  - Matching is by shared words of 3 or more letters or digits (Marathi, Hindi and English text work). Common English words (for example "the", "what", "how", "please", "thanks") are ignored. A word match in the Title counts double a word match in the Answer.
  - The top 3 matching entries are added to the AI prompt for the reply (generate reply) and for AI suggestions (suggest replies). Each answer is cut to 800 characters in the prompt.
  - If no entry matches, nothing from the knowledge base is added.
  - The prompt tells the AI to use these facts as reference only, and to not guess when the answer is not in the knowledge base.
- The same entries can be listed, added and changed through the REST API (`/api/v1/knowledge-base`, KnowledgeController) and the MCP tools kb_list, kb_add and kb_update. These are not covered on this page.
- Every save and delete writes an activity log entry (module `knowledge_base`): `create` or `update` "Knowledge base entry saved", and `delete` "Knowledge base entry deleted".
- The table, the entries and the permission check are per client (tenant). Permission denied: AJAX calls get HTTP 403 with "Permission denied."; page calls go to the permission denied page.
- Not verified: the exact list of AI features that show "AI Suggest" in the inbox (the screen text says so; the button was not traced in code here).
### If something goes wrong
- "Enter a title, for example the customer question." - the Title is empty or only spaces. Enter a title.
- "Enter the answer or details." - the Answer is empty or only spaces. Enter the answer.
- "The answer is too long. Keep it under 4000 characters." - shorten the answer, or split it into two entries.
- "Entry not found." - the entry was deleted in another window. Reload the page.
- "Permission denied." (HTTP 403) - the user does not have `ai.use`. Ask an admin for the permission.
- The warning "AI is switched off..." shows - turn on AI in Settings > AI Bot & Copilot. Entries are kept, but they are not used until AI is on.
- The AI does not use an entry - check that the entry is Active, that the words in the customer message share 3 or more letters with the Title or Answer, and that the entry is in the newest 300 active entries.



## Settings > Developer API Keys > Webhook Endpoints
> **Pre-requisites**
> - Permission `settings.view` to open the screen, and `settings.edit` to add, change, rotate, test or delete an endpoint.
> - Open it from Settings > Developer API Keys, button "Outgoing webhooks". The button is hidden in platform mode.
> - Your receiving system must have a public `https://` URL on port 443 that resolves to a public IPv4 address.
> - The cron job `webhooks:deliver` must run for queued calls to be sent (see the schedule note under Rules and limits).
**Where:** `/webhook-endpoints` | **Permission:** `settings.view` (page), `settings.edit` (all changes) | **Controller:** `WebhookEndpoints::index`
Outgoing webhooks send a JSON POST to your own system when something happens in Sateri Connect (a customer message, a message status change, or a paid payment link). Each call is signed with a secret that you can rotate.
> **Menu:** no sidebar item was found. The screen is opened from the Settings page (tab Developer API Keys, button "Outgoing webhooks").
### What you see on the screen
- Header button **Add endpoint** (only with `settings.edit`).
- Card **Endpoints**: a short note (JSON POST, retries up to 5 times at 1 min, 5 min, 30 min, 2 h, 6 h; URL must be https on port 443 and reachable from the internet). Table columns:
  - Name.
  - URL (monospace).
  - Events (comma-separated event names).
  - Status: green badge Active, or grey badge Off.
  - Actions (only with `settings.edit`): Send a test event, Edit, Rotate secret, Delete.
  - When there are no endpoints: "No endpoints yet.".
- Card **Verify the signature**: the headers sent with each call (X-Webhook-Event, X-Webhook-Id, X-Webhook-Timestamp, X-Webhook-Signature: sha256=...), how to compute the HMAC, and the 5-minute timestamp rule. Answer with any 2xx status to confirm.
- Card **Recent calls**: the last 20 calls. Columns: Time, Endpoint (name, or "-"), Event, Status (badge: sent green, failed red, pending yellow), Attempts, Last result (the error text, or "HTTP <code>", or "-"). When empty: "Nothing sent yet.".
- Dialog **Add endpoint** or **Edit endpoint**:
  - Name (required, max 100 characters; placeholder "My CRM").
  - URL (required, max 500 characters; placeholder https://example.com/hooks/sateri).
  - Events: checkboxes for message.received, message.status and payment.paid (see the event list below).
  - Status: Active or Off. Shown only when editing.
  - Cancel and Save buttons.
- Popup **Signing secret** (after Add, Rotate). Text: "Copy it now. It is not shown again." Button: "I have copied it".
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Add endpoint (header) | Opens the empty Add dialog | Page `/webhook-endpoints` / `settings.view`; save is POST `/webhook-endpoints` (CSRF) / `settings.edit` |
| Send a test event (paper plane) | Sends one "ping" call now and shows the result | POST `/webhook-endpoints/{id}/test` (CSRF) / `settings.edit` |
| Edit (pen) | Opens the dialog filled with the endpoint (Name, URL, Events, Status) | Save is POST `/webhook-endpoints/{id}` (CSRF) / `settings.edit` |
| Rotate secret (key) | Asks "Rotate the secret for "<name>"?" with the text "The old secret stops working at once. Update your receiver with the new one." and button "Yes, rotate". Then shows the new secret once. | POST `/webhook-endpoints/{id}/rotate` (CSRF) / `settings.edit` |
| Delete (trash) | Asks "Delete "<name>"?" with the text "Its queued and past calls are removed too." and button "Yes, delete". Then deletes the endpoint and its call log. | POST `/webhook-endpoints/{id}/delete` (CSRF) / `settings.edit` |
| Save (dialog) | Saves a new or changed endpoint | As above |
| Cancel (dialog) | Closes the dialog | None |
There is no bulk action on this screen. The Recent calls table has no buttons.
### Step by step
**Task: Add an endpoint**

1. Open Settings, go to the Developer API Keys tab, and click **Outgoing webhooks**.
2. Click **Add endpoint**.
3. Enter the **Name** and the **URL** (https, port 443).
4. Tick one or more events.
5. Click **Save**. A **Signing secret** popup shows the secret. Copy it now.
6. Click **I have copied it**. The page reloads.

**Task: Test an endpoint**

1. Click the paper plane icon on the row.
2. Read the toast. On success it shows "Your endpoint answered HTTP <code>." and the page reloads after about 1.2 seconds. The test call appears in Recent calls with event "ping".

**Task: Change an endpoint**

1. Click the pen icon, change the Name, URL, Events or Status, and click **Save**. The secret does not change.

**Task: Rotate the secret**

1. Click the key icon, then **Yes, rotate**.
2. Copy the new secret from the popup before you click **I have copied it**. The old secret stops working at once.

**Task: Delete an endpoint**

1. Click the trash icon, then **Yes, delete**. The page reloads.

**Task: Verify a call on your side**

1. Read the raw request body.
2. Compute HMAC-SHA256 over the timestamp header, a dot, and the raw body, using the secret, and write the result as hex.
3. Compare it with the value after "sha256=" in X-Webhook-Signature.
4. Reject the call if the timestamp is more than 5 minutes old. Answer with any 2xx status.

### Rules and limits
- Name: required after trimming. Longer than 100 characters is cut to 100 characters on save.
- URL: max 500 characters, must start with https://, must have a host, must not contain a username or password, and must use port 443 (or no port). The host must resolve to a public IPv4 address (all of its addresses must be public). The check runs on save and again before each call. Localhost and private or reserved addresses are refused.
- Redirects are not followed. Each call is pinned to the checked IP address and has an 8-second timeout (5 seconds to connect).
- Events: at least one must be ticked. Allowed values are the three events below. Other values are ignored.
- Maximum 10 endpoints per client. The 11th add returns "You can add up to 10 endpoints.".
- Secret: created on add as a `whsec_` value (48 hex characters after the prefix). Shown once. Stored encrypted. Rotate creates a new secret.
- Status: Active endpoints get new calls. Off endpoints get no new calls. An endpoint switched off or deleted before a queued call is sent is marked failed with "Endpoint removed or switched off.".
- Events and payloads (the body is JSON: `event`, `created_at` (UTC, ISO 8601) and `data`):
  - `message.received` (Customer message received): sent when an inbound customer message is saved from the WhatsApp webhook. Data: message_id, conversation_id, channel, type, text, media_url, received_at, contact (id, name, mobile).
  - `message.status` (Message status changed: sent, delivered, read, failed): sent when a message status update arrives. Data: message_id, wa_message_id, contact_id, campaign_id, status, error.
  - `payment.paid` (Payment link paid): sent when a customer payment link is paid. Data: link_id, contact_id, amount, currency, payment_id, paid_at.
  - Test call: event `ping` with data message "Test event from Sateri Connect". It is not one of the three events.
- Queueing: the event request only adds rows to the call queue. The call to your system is made later by the cron job.
- Cron `webhooks:deliver`: for each active client it sends up to 50 due calls per run, then deletes call logs older than 14 days (up to 1000 rows per run). The schedule is not verified: the command's own comment says every minute, and the project CLAUDE.md says every 10 minutes.
- Retries: a failed call (non-2xx, timeout, or connection error) is tried again after 1 min, 5 min, 30 min, 2 h and 6 h. After 5 attempts the status becomes failed (so 5 attempts in total, which is the first try plus 4 retries). The screen text says "retried up to 5 times", which can be read as 5 retries. A call is claimed for 120 seconds while it is sent, so two runs do not send the same call.
- Test call: sent at once, not queued. It is not retried; a failure is marked failed straight away.
- Statuses in Recent calls: pending (waiting for the next attempt), sent (any 2xx answer), failed (5 failed attempts, a test failure, or endpoint removed or switched off).
- Activity log entries (module `webhooks`): `create` "Outgoing webhook endpoint added", `update` "Outgoing webhook endpoint updated", `update` "Outgoing webhook secret rotated", `delete` "Outgoing webhook endpoint deleted". Test calls are not logged in the activity log.
- Deleting an endpoint also deletes all its call rows in Recent calls.
- Not verified: the exact keys of the EncryptionService (the secret is encrypted with the app encryption service; the key setup was not read).
### If something goes wrong
- "Enter a name for this endpoint." - the Name is empty after trimming.
- "Enter an https:// URL (max 500 characters)." - the URL is empty or longer than 500 characters.
- "The URL must start with https://." - use https.
- "The URL must not contain a username or password." - remove the user part from the URL.
- "Only the standard HTTPS port (443) is allowed." - remove the port number or use 443.
- "The host must resolve to a public internet address." - the host is localhost, a private address, or does not resolve. Use a public domain name.
- "Pick at least one event." - tick at least one event.
- "You can add up to 10 endpoints." - delete an unused endpoint first.
- "Endpoint not found." (HTTP 404) - the endpoint was deleted in another window. Reload the page.
- Test toast "Test failed: HTTP <code>" - your system answered with a non-2xx status. Check your receiver.
- Test toast "Test failed: Host does not resolve to a public address." - the host changed to a private address or does not resolve now.
- Test toast "Test failed: Connection failed." or "Test failed: Could not send." - the connection failed or timed out (8 seconds). Check that the URL is reachable from the internet on port 443.
- Recent calls shows "pending" for a long time - the cron job `webhooks:deliver` is not running or is not set up for this client. Check the cron setup.
- Recent calls shows "failed" with "HTTP <code>" after 5 attempts - your system kept answering with an error. Fix the receiver, then send a test event.
- Recent calls shows "Endpoint removed or switched off." - the endpoint was switched Off or deleted before the call was sent. Set it to Active again. Calls that were already failed are not sent again.
- "Permission denied." (HTTP 403, AJAX) - the user does not have `settings.edit` (or `settings.view` for the page).
- Lost secret - the secret is not shown again. Click **Rotate secret** to create a new one, and update your receiver.

## Marketing > Broadcasts > Recent Campaigns
> **Pre-requisites**
> - Permission `campaigns.view` to open the page. `campaigns.create` is needed to start a WhatsApp campaign, `emails.send` to start an email campaign.
> - A WhatsApp provider (Meta or External) saved in platform settings, for WhatsApp sends.
> - An email provider saved in platform settings (see Email Settings), for email sends.
> - At least one contact group (tag) with contacts that have a phone or email.
> - Cron `campaigns:process` running every minute, so scheduled campaigns start on time.

**Where:** `/campaigns` | **Permission:** `campaigns.view` | **Controller:** `Campaigns::index` (table rows from `Campaigns::data`)

This is the list of all broadcast campaigns. You can switch between WhatsApp and Email campaigns, filter them, open them, edit draft-like campaigns and delete WhatsApp campaigns. New campaigns are created with the New Campaign wizard.

### What you see on the screen
- Page header buttons: a Refresh icon button, an Export Report button, and a New Campaign dropdown.
- The New Campaign dropdown has WhatsApp Campaign (needs `campaigns.create`), Email Campaign (needs `emails.send`) and a disabled "SMS Campaign - Coming soon" item.
- WhatsApp quality banner (only when the WhatsApp number is not in good health). It is amber for a quality warning ("flagged") and red when Meta has restricted the number. It shows the quality rating, messaging limit and last update time. WhatsApp campaigns are paused while it is shown.
- Channel tabs: WhatsApp Campaigns (default) and Email Campaigns. The status filter is kept when you switch tabs.
- Filter bar: a search box, a Status select (All status, Draft, Scheduled, Queued, Running, Sending, Completed, Sent, Paused, Failed, Cancelled), a Sort select (Latest, Oldest, Name), a Filter button and a Reset link.
- Table "Recent campaigns" with the columns Campaign Name, Label, Campaign Type, Channels, Status, Contacts, Sent, Actions and Created (hidden). A total count is shown in the card header.
- WhatsApp rows: Label comes from the saved audience label (or "All Contacts"). Campaign Type is the template name. Contacts is the total contacts and Sent is the sent count.
- Email rows: Label comes from the saved label. Campaign Type is the subject. Contacts is the number of recipients stored on the campaign. Sent is the sent count.
- Empty state text: "No campaigns yet. Create a WhatsApp or Email campaign to start broadcasting." with a New campaign button.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Refresh (icon button) | Reloads the campaign table | none (client only) |
| Export Report | Opens the WhatsApp analytics tab | `analytics?tab=whatsapp` (analytics page, not in this guide) |
| New Campaign > WhatsApp Campaign | Opens the New Campaign wizard on the WhatsApp channel. The button is hidden without the permission. | `campaigns.create` (checked again in the wizard) |
| New Campaign > Email Campaign | Opens the wizard on the email channel | `emails.send` |
| I have reviewed (quality banner) | Marks the quality warning as reviewed. Posts to `campaigns/health/acknowledge`. The action is not written to the activity log. | `campaigns/health/acknowledge`, `campaigns.start` |
| Search box | Searches campaign name and template name. For WhatsApp it also searches the label stored in the payload. For email it searches name, label and subject. | `campaigns/data`, `campaigns.view` |
| Status select | Filters by exact status value | `campaigns/data`, `campaigns.view` |
| Filter | Reloads the page with channel, status, q and sort in the URL | `campaigns`, `campaigns.view` |
| Reset | Clears all filters | `campaigns` |
| Channel tab (WhatsApp / Email) | Switches the table to that channel | `campaigns?channel=whatsapp` or `campaigns?channel=email` |
| View (eye icon) | Opens the campaign detail page. WhatsApp: `campaigns/{id}`. Email: `campaigns/email/{id}`. | `campaigns.view` |
| Edit (pencil icon, WhatsApp rows only) | Opens the edit form. Shown only for status draft, scheduled or paused. | `campaigns/{id}/edit`, `campaigns.edit` |
| Delete (trash icon, WhatsApp rows only) | Deletes the WhatsApp campaign after a confirmation. The server refuses it while the campaign is running or scheduled. | `POST campaigns/{id}/delete`, `campaigns.delete` |
| New campaign (empty state) | Opens the wizard for the current channel | `campaigns.create` or `emails.send` |

### Step by step
**Task: Find a campaign**
1. Open Marketing > Broadcasts.
2. Click WhatsApp Campaigns or Email Campaigns.
3. Type part of the name in the search box and pick a status if needed.
4. Click Filter. Click Reset to see everything again.
5. Click the eye icon to open the campaign.

**Task: Delete a WhatsApp campaign**
1. Find the campaign and click the trash icon.
2. Confirm the dialog.
3. If the server refuses, pause or cancel the campaign first and try again.

### Rules and limits
- Email campaigns cannot be edited or deleted from this table. Use Email Manager for that.
- The Edit button is shown only for draft, scheduled and paused WhatsApp campaigns, and the edit page also refuses other statuses.
- Delete removes the campaign, its queued messages and its recipient rows. It is refused for running and scheduled campaigns with the message "Pause or cancel the campaign before deleting." Activity log entry: module `campaigns`, action `delete`, "Campaign deleted".
- Filter status values come from the page list. Status values that are not in the list can still be sent in the URL, but only letters and underscores up to 20 characters are accepted.
- The Sort select value is passed to the page. How the server applies it is not verified; the table orders by created date by default.
- Clicking the quality banner button does not change any campaign. It only hides the reminder for this review.

### If something goes wrong
- "You do not have permission to create WhatsApp campaigns." or "...Email campaigns." - the user lacks `campaigns.create` or `emails.send`.
- "Campaign not found." - the campaign was deleted or the link is wrong. You are sent back to the list.
- "Pause or cancel the campaign before deleting." - the campaign is running or scheduled.
- "Policy blocked: Meta has restricted this WhatsApp account..." - WhatsApp campaigns cannot start until the quality issue is reviewed in WhatsApp Manager and the banner button is clicked.
- The table shows "No campaigns yet." - no campaign matches the filters, or none exists for this channel.

---

## Marketing > Broadcasts > New Campaign Wizard
> **Pre-requisites**
> - `campaigns.create` for a WhatsApp campaign, `emails.send` for an email campaign.
> - `campaigns.start` to run or schedule a WhatsApp campaign. `emails.send` is needed to run or schedule an email campaign.
> - At least one contact group (tag) with contacts. Contacts need a WhatsApp opt-in for WhatsApp campaigns and an email address for email campaigns.
> - WhatsApp: at least one APPROVED template (sync first). Email: a verified sender if you do not use the default sender.
> - Permission `templates.create` or `chat.send` to upload a WhatsApp header media file. Without it the upload returns 403.

**Where:** modal on `/campaigns` opened by `?new=whatsapp` or `?new=email` (also `/campaigns/create?channel=...`, which redirects to the list) | **Permission:** `campaigns.create` (WhatsApp) / `emails.send` (email) | **Controller:** `Campaigns::wizardData`, `wizardStore`, `wizardRun`, `wizardSchedule`, `audiencePreview`, `createLabel`

A 5-step wizard. Steps 1 and 2 choose the audience. Step 3 chooses the template (WhatsApp) or the email content. Step 4 fills the template details or email details. Step 5 shares, schedules or runs the campaign. Each Next click on step 4 saves the campaign as a draft.

### What you see on the screen
- Header: title (changes by step), Sender picker and Manage link (email only), Help guide link (hidden by default), Close (x).
- Step 1 (Name and contact group): Name input with a counter (max 30), Contact group(s) dropdown with a search box, Select all checkbox, Clear link and a count of selected groups. Buttons: Upload New Label (opens a small box to create a new group), Manage contacts (opens Contacts in a new tab).
- Step 2 (Audience): the selected group chip; an Audience Breakdown with chips Total, Phone, Email, Eligible (WhatsApp-eligible contacts) and Skipped (shown only if any are skipped); View Full List; Add attribute and Verify attribute buttons. Each attribute row has a field, a condition (Equals, Contains, Starts with, Not equals), a value and a remove button.
- Audience list modal: tabs All, Eligible, Skipped, Phone; a search box; a table with #, Contact Name, Mobile, Email, Status and Reason / Eligibility Note; a summary line.
- Step 3 (WhatsApp template): a red sync notice with a SYNC button, a search box and template cards. Only approved templates are shown. Each card has a Use Template button.
- Step 3 (Email content): Email builder / template dropdown (Custom HTML or a saved email template), Subject input and an email content editor.
- Step 4 (WhatsApp details): Upload file box (click, drag and drop, Choose File button) with a "paste media URL" field, and a Variable mapping list. Each template variable has a source (a contact field, or Custom value) and a custom text box. A phone-style Preview shows the message.
- Step 4 (Email details): reads the subject and HTML from step 3 for the preview.
- Step 5 (Share): Sharing to (label chip), Audience (contact count), Sender (email only), Template used card, and a Schedule for picker (datetime-local, in app timezone) that appears after you click Schedule Campaign.
- Footer buttons: Next (steps 1 to 4), Back (arrow, steps 2 to 5), Schedule Campaign and Run Campaign (step 5 only).

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Next (steps 1-4) | Validates the step and moves forward. Step 1 runs an audience preview. Step 2 runs it again. Step 4 saves the draft. | `campaigns/audience-preview` (view or email permission), `campaigns/wizard` (create permission) |
| Back (arrow) | Goes to the previous step. Hidden on step 1. | none |
| Close (x) and Cancel | Closes the modal without saving more | none |
| Upload New Label | Shows the new-label box | none |
| Create (new label) | Creates a contact group named from the input (max 100). If the name exists it is reused and the response says "Label already exists." | `POST campaigns/labels`, `campaigns.create` or `emails.send` |
| Manage contacts | Opens Contacts in a new tab | `contacts` |
| Total / Phone / Email / Eligible / Skipped chips | Opens the audience list modal on that tab | none (uses loaded preview) |
| View Full List | Opens the audience list modal | none |
| Add attribute | Adds an attribute filter row | none |
| Verify attribute | Re-runs the audience preview with the current attribute rows and shows the total | `POST campaigns/audience-preview` |
| SYNC (step 3) | Syncs templates from the provider and reloads the template cards | `POST templates/sync`, `templates.sync` |
| Use Template (card) | Selects the template for the campaign | none |
| Choose File / drop zone | Uploads a header media file for the template header | `POST templates/header-media`, `templates.create` or `chat.send` |
| Schedule Campaign (step 5) | First click shows the date picker. Second click (Confirm Schedule) schedules the campaign. | WhatsApp `campaigns/wizard/whatsapp/{id}/schedule` with `campaigns.start`; email `campaigns/wizard/email/{id}/schedule` with `emails.send` |
| Run Campaign (step 5) | Starts the campaign now and opens its detail page | WhatsApp `campaigns/wizard/whatsapp/{id}/run` with `campaigns.start`; email `campaigns/wizard/email/{id}/run` with `emails.send` |
| Help guide | Opens the Templates page in a new tab (hidden by default) | `templates` |

### Step by step
**Task: Create a WhatsApp campaign and send it now**
1. Open Broadcasts and click New Campaign > WhatsApp Campaign.
2. Step 1: type a name (max 30 characters). Select one or more contact groups. Click Next.
3. Step 2: check the Total, Phone and Eligible counts. Add attributes if you need to filter. Click Verify attribute if you changed them. Click Next.
4. Step 3: click SYNC if the template you want is missing. Click Use Template on an approved card. Click Next.
5. Step 4: if the template has an image, video or document header that needs an upload, upload a file or paste a public media URL. Map every variable to a contact field or type a custom value. Click Next. The draft is saved.
6. Step 5: check the audience, template and sender. Click Run Campaign.

**Task: Create an email campaign and schedule it**
1. Click New Campaign > Email Campaign.
2. Step 1: name (max 30 characters) and contact group(s). Click Next.
3. Step 2: check the email count. Click Next.
4. Step 3: optionally pick an email builder. Enter the subject (required). Enter the content. Pick a sender in the header (or leave the default). Click Next.
5. Step 4: review the content. Click Next. The draft is saved.
6. Step 5: click Schedule Campaign, pick a date and time in the future, and click Confirm Schedule.

### Rules and limits
- Campaign name: required, at most 30 characters, on both channels (the edit form allows 191, see the edit section).
- WhatsApp audience: at least one contact group. Preview must find contacts. At least one contact must be WhatsApp-eligible, or the draft is refused. Contacts are excluded for these reasons (labels shown in the UI): No valid mobile; Blocked / inactive; Opted out (STOP); No WhatsApp opt-in recorded; Paused after delivery failure; Already got a campaign in last 24h; Marketing frequency cap; Duplicate mobile; Consent columns missing (run migrations).
- WhatsApp template: must be APPROVED. The wizard lists only approved templates. Run also checks the template again (send guard) and refuses PENDING, REJECTED, PAUSED, DISABLED or DELETED templates.
- WhatsApp template variables: every variable must have a mapping. Otherwise the draft is refused with "Map every template variable before continuing: {{n}}."
- WhatsApp media header: if the template header is IMAGE, VIDEO or DOCUMENT, the Meta approval sample cannot be reused. You must upload a file or give a public https URL that is not a Meta or Facebook CDN link. Localhost URLs cannot be sent. The media type must match the header type.
- WhatsApp header upload (`templates/header-media`): JPG or PNG images only (WEBP and GIF are refused by the server), PDF, MP4 and 3GPP video, max 16 MB.
- WhatsApp run checks, in order: campaign status must be draft, scheduled or paused; WhatsApp health must be OK (otherwise error 423); wallet must be ON for Meta provider; quiet hours (for External bulk sends) block the start with a 422 error; the wallet must cover the estimated cost and the daily or monthly spend limit must have room; the Meta daily messaging limit must cover the audience. A failed wallet check cancels the queued messages.
- Contacts without a WhatsApp opt-in may get a consent request (Agree / Stop) instead of a campaign message. The result message says how many requests were sent.
- Email audience: contacts with a valid email address, unique, saved as a list at draft time. Email campaigns in this wizard have no 100-recipient limit (the limit applies to Email Manager campaigns and bulk email).
- Email sender: must be a verified sender for the active provider. The default sender is used when none is chosen.
- Email subject: required. If a builder is chosen and subject is empty, the builder subject is used.
- Schedule: the date must be in the future (one minute grace in the browser). WhatsApp schedule stores the audience and sets status scheduled. Email schedule sets status queued. The cron job starts due campaigns.
- Email run: `EmailCampaignService::dispatch` runs the same rules as Email Manager campaigns (reputation guard, suppression list, tracking, footer). See the Email Manager campaigns tab.
- Activity log entries: `campaigns` create (draft saved), schedule, run ("WhatsApp broadcast launched" or "Email campaign launched"), and `tags` create for a new group.
- Double submit: Next, Run and Schedule buttons are disabled while the request is running.

### If something goes wrong
- "Enter a campaign name." / "Campaign name must be 30 characters or less." - step 1 name is empty or too long.
- "Select at least one contact group." - no group chosen.
- "No contacts found for this label. Click Verify attribute or choose another label." - the audience is empty.
- "No phone numbers found for this audience." / "No emails found for this audience." - the group has no contact with a phone or email.
- "No contact in this audience has WhatsApp opt-in (...)." - no WhatsApp-eligible contact. Record consent on Contacts first.
- "Select a WhatsApp template (click Use Template)." - no template chosen.
- "Map every template variable before continuing." - a variable has no mapping.
- "Template X requires a IMAGE header upload. The Meta approval sample cannot be reused at send time." - upload a file or a public URL.
- "Header media must be uploaded so WhatsApp can fetch it. Localhost URLs cannot be delivered." - use an uploaded file.
- "Email subject is required." - subject empty and no builder subject.
- "No contacts with email matched these groups/filters." - the group has no valid email.
- "Selected sender is not verified for the active email provider." - pick another sender or use Default.
- "Schedule time must be in the future (...)." - pick a later date and time.
- "Campaign has no audience." - the saved draft lost its audience; edit and save again.
- WhatsApp run errors from the wallet (HTTP 402): "The WhatsApp wallet is off, so sending is paused...", "Spending limit reached...", "Insufficient wallet balance...", "No WhatsApp rate is set for the country...".
- Quiet hours: "Quiet hours are on (no marketing messages until ...). Schedule this campaign for that time or later."
- Meta messaging limit: "Policy blocked: Meta messaging limit is N customers per 24h..."

---

## Marketing > Broadcasts > WhatsApp Campaign Detail
> **Pre-requisites**
> - Permission `campaigns.view` to open. `campaigns.start` for the Send now, Pause, Resume and Cancel buttons.
> - A WhatsApp provider saved in platform settings for the campaign to send.
> - Cron `campaigns:process` and `queue:process` running for queued messages to go out. The page also processes a small batch itself while the campaign is running.

**Where:** `/campaigns/{id}` | **Permission:** `campaigns.view` | **Controller:** `Campaigns::show` (live data from `Campaigns::progress`, recipients from `Campaigns::recipientsData`)

Shows one WhatsApp campaign: its status, progress, delivery counts, actions, delivery mix and every recipient.

### What you see on the screen
- Back button (to the Broadcasts list).
- Campaign name and status badge. A Live updating badge (pulsing) is shown while the campaign is running, scheduled, queued or processing. It shows "Updated" otherwise.
- Refresh button.
- Started / Done times.
- Progress bar with the label "Progress - sent / total".
- Metric tiles: Sent, Delivered, Read, Failed, Replies.
- Action buttons, depending on status (see the table).
- Right column: a Delivery mix chart and a details panel.
- Recipients table (`campaignContactsTable`) with the columns Contact, Mobile, Status, Sent, Delivered, Read (Opened) and Error.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Back | Returns to Broadcasts | `campaigns` |
| Refresh | Reloads the metrics now | `campaigns/{id}/progress`, `campaigns.view` |
| Send now (status draft, scheduled or paused) | Asks "Start sending now?", then starts the campaign with its saved audience | `POST campaigns/{id}/send-now`, `campaigns.start` |
| Pause (status running) | Pauses sending and cancels the pending messages | `POST campaigns/{id}/pause`, `campaigns.start` |
| Resume (status paused) | Restarts sending and re-queues the cancelled messages | `POST campaigns/{id}/resume`, `campaigns.start` |
| Cancel (status running, paused or scheduled) | Asks "Cancel this campaign?", then cancels it for good | `POST campaigns/{id}/cancel`, `campaigns.start` |
| Recipients table search, sort and paging | Server-side list of recipients | `campaigns/{id}/recipients-data`, `campaigns.view` |

### Step by step
**Task: Watch a running campaign**
1. Open the campaign from the list.
2. The page refreshes itself every 9 seconds while the campaign is active. Use Refresh for an immediate update.
3. Check Failed and the Error column of the recipients table.

**Task: Pause and resume**
1. Click Pause. The pending messages are cancelled and the status becomes paused.
2. Click Resume when ready. The cancelled messages are queued again.

**Task: Cancel**
1. Click Cancel and confirm. Messages that are pending or being processed are cancelled. The campaign is marked cancelled with a completion time.

### Rules and limits
- Status flow: draft, scheduled, paused, running, completed, cancelled. A campaign is marked completed when all its messages are done (`completeIfFinished`, also run by cron).
- Send now / start works from draft, scheduled or paused. It needs an audience, a template that is still APPROVED, WhatsApp health OK, a wallet that covers the cost, and the messaging limit (see the wizard rules). Messages go out at once: up to 500 are processed in the same request. Messages that still fail after that are marked failed with the note "Send failed during campaign start (not retried automatically)."
- Pause works only on running campaigns. Resume works only on paused campaigns. Cancel does not work on completed or cancelled campaigns ("Campaign is already completed").
- Each progress refresh on a running campaign also updates delivery receipts, processes up to 10 queued messages and updates the counters.
- Scheduled campaigns are started by cron `campaigns:process` when their time has come. If the wallet is off, has no balance or hits the limit, the campaign is paused automatically (error code 402) and must be resumed from this page.
- Activity log entries: `run` (launched), `pause`, `resume`, `cancel`, `schedule`, and an `update` entry when delivery receipts are aligned.
- Recipient table rows come from the campaign's recipients. Each row shows the time of send, delivery and read (or the error).

### If something goes wrong
- "Only running campaigns can be paused." - the campaign is not running.
- "Only paused campaigns can be resumed." - the campaign is not paused.
- "Campaign cannot be started from status: X" - the campaign is already running or finished.
- "Select an audience (all contacts, specific contacts, or tags) before starting." - no audience saved. Edit the campaign and pick a group.
- "Policy blocked: Meta has restricted this WhatsApp account..." or "...flagged this WhatsApp number for low quality..." - review WhatsApp Manager, then click "I have reviewed" on the Broadcasts page.
- "No eligible WhatsApp recipients. ..." - all contacts were excluded. The message gives the reasons.
- A campaign shows status paused with a wallet message - fix the wallet and click Resume.
- The page says "Campaign not found." - wrong ID or the campaign was deleted.

---

## Marketing > Broadcasts > Email Campaign Detail
> **Pre-requisites**
> - Permission `campaigns.view` to open. `emails.send` to see and use the Broadcast Now button.
> - An email provider saved in platform settings (SMTP, SendGrid, Amazon SES or External).
> - For open and click numbers: tracking works only for campaigns sent through the campaign code (see the tracking section).

**Where:** `/campaigns/email/{id}` (also `/campaigns/{id}?channel=email`) | **Permission:** `campaigns.view` | **Controller:** `Campaigns::showEmail` (live data from `Campaigns::progress`, recipients from `Campaigns::emailRecipientsData`)

Shows one HTML email campaign: delivery, opens, clicks, the recipient list and the message preview.

### What you see on the screen
- Back to Email campaigns (`campaigns?channel=email`) and a link to Email Manager > Marketing Campaigns.
- Campaign name, status badge and a Sending badge while the campaign is active.
- Refresh button.
- Broadcast Now button (only for status draft or failed, and only with `emails.send`).
- Delivery Issue banner: shows the last error text when there is one.
- Metric cards: Recipients (target count), Sent (with the percentage dispatched), Failed, Opens (unique opens, open rate and total opens), Clicks (unique clicks, click rate and total clicks).
- Delivery details: dispatched time, the provider label (for example "Amazon SES" or "External AI") and the status.
- Recipients table (`recipientsTable`) with a "Filter recipient..." box and the columns Recipient, Delivery Status, Opens and Clicks.
- Message Preview panel: From (provider label), Subject, Target count and the rendered HTML body.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Back to Email campaigns | Opens the email campaign list | `campaigns?channel=email`, `campaigns.view` |
| Email Manager link | Opens Email Manager > Marketing Campaigns | `email-manager?tab=campaigns`, `emails.view` |
| Refresh | Reloads the numbers and the recipient table | `campaigns/{id}/progress`, `campaigns.view` |
| Broadcast Now (draft or failed) | Asks for confirmation, then sends the campaign through the active provider | `POST email-manager/campaigns/{id}/send`, `emails.send` |
| Recipient filter box | Searches the recipient list by email or name (about 350 ms after typing) | `campaigns/email/{id}/recipients-data`, `campaigns.view` |

### Step by step
**Task: Send a draft email campaign**
1. Open the campaign from the email list.
2. Check the Recipients count and the Message Preview.
3. Click Broadcast Now and confirm.
4. Wait for the success message. The page reloads its numbers.

**Task: Check who opened or clicked**
1. Type the address in the Filter recipient box.
2. Read the Opens and Clicks columns for that person.

### Rules and limits
- Recipients come from the campaign's stored list. For a label-based campaign, they are the contacts of that label with a valid email.
- Unique opens = recipients with at least one open divided by the sent count, times 100 (rounded to one decimal). Clicks work the same way.
- Recipient status comes from the send log. If there is no log row, the campaign status is used (sent, failed or queued).
- The status of the campaign decides whether Broadcast Now shows. Sending a campaign that has failed recipients sends only to recipients who did not receive it yet.
- Activity log entries are written by the send (`email_campaign_sent` or `email_campaign_failed`, module `emails`).

### If something goes wrong
- "Email campaign not found." - wrong ID or the campaign was deleted. You are sent back to the email list.
- The Broadcast Now button is missing - the status is not draft or failed, or the user lacks `emails.send`.
- A Delivery Issue banner appears - read the message. It is the last provider or reputation error.
- "Bulk and campaign emails are paused to protect your sender reputation..." - see the reputation rules in the Email Manager section.
- Opens and clicks stay at 0 - tracking only works for campaigns sent through the campaign code and when the mail client loads images or follows links.

---

## Marketing > Broadcasts > Edit WhatsApp Campaign
> **Pre-requisites**
> - Permission `campaigns.edit` to open and save. `campaigns.start` for the Schedule and Send now buttons.
> - The campaign status must be draft, paused or scheduled.
> - At least one APPROVED WhatsApp template (sync templates first).

**Where:** `/campaigns/{id}/edit` | **Permission:** `campaigns.edit` | **Controller:** `Campaigns::edit` (page), `Campaigns::update` (save), `Campaigns::preview` (preview endpoint)

Older full-page form to change a WhatsApp campaign. The step-by-step wizard is the normal way to create one.

### What you see on the screen
- Back button.
- Campaign name (required).
- Template select (approved templates only) and a Template preview card.
- Variable mapping area (loaded from the template variables).
- Audience: an All active contacts checkbox, a Contacts multi-select (up to 2000 active contacts), and a Customer Groups multi-select.
- A Schedule for later checkbox with a Scheduled at date and time field.
- Footer buttons: Save draft, Preview, Schedule (if `campaigns.start`), Send now (if `campaigns.start`), Cancel.
- A preview modal ("Campaign preview").

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Save draft | Saves changes and keeps the status | `POST campaigns/{id}` with action draft, `campaigns.edit` |
| Preview | Opens the preview modal. No JavaScript handler for this button was found in the code read, so it may do nothing (not verified in a browser). | `POST campaigns/{id}/preview`, `campaigns.view` |
| Schedule | Saves the audience and schedules the campaign at the given date and time | `POST campaigns/{id}` with action schedule, `campaigns.start` |
| Send now | Asks "Send this campaign now?", saves, then starts the campaign | `POST campaigns/{id}` with action send_now, `campaigns.start` |
| Cancel | Returns to the list without saving | `campaigns` |

### Step by step
**Task: Change the template or audience of a draft**
1. Open the draft from Broadcasts and click Edit.
2. Change the name, template, audience or schedule.
3. Click Save draft.

**Task: Schedule an edited campaign**
1. Tick Schedule for later and pick a future date and time.
2. Click Schedule.

### Rules and limits
- Only draft, paused and scheduled campaigns can be edited. Other statuses are refused.
- Name: required, max 191 characters on this form (the wizard limits it to 30).
- Message type must be template, text, image or document.
- Schedule needs a valid date and time.
- Activity log entry: `campaigns` update, "Campaign updated".

### If something goes wrong
- "Only draft, paused, or scheduled campaigns can be edited." - the campaign is running, completed or cancelled.
- "Campaign cannot be edited in its current status." - same rule on save.
- "A valid scheduled_at datetime is required to schedule." - the date field is empty or invalid.

---
## Marketing > Email Manager > Overview
> **Pre-requisites**
> - Permission `emails.view` to open the page. `emails.send` for drafts, sending and Quick Send. `emails.delete` for deletes.
> - An email provider saved in platform settings. The header shows which one is active.
> - For Amazon SES: credentials saved in platform settings (see Email Settings).

**Where:** `/email-manager?tab=campaigns|builder|drips|verifier|senders` | **Permission:** `emails.view` | **Controller:** `EmailManager::index` (table rows from `EmailManager::campaignsData`)

The hub for email marketing. It holds five tabs: Marketing Campaigns, Templates & Builder, Auto Drips, List Verifier and Sender Identities. Single and bulk compose, the email template list and Email Settings are linked from here.

### What you see on the screen
- Title area: an "Active Transport" chip showing the provider label (for example "Amazon SES" or "SMTP").
- Header buttons: Quick Send dropdown (needs `emails.send`), Sender & Domain Identity (opens the Sender Identities tab), Analytics & Reports (opens `analytics?tab=email`), Email Settings (opens `settings/email`).
- Quick Send dropdown items: Single Email and Bulk Broadcast.
- Compliance banner (shared with Email Settings): a red alert when bulk and campaign sends are paused by the reputation guard, and an amber alert asking for a business postal address when none is saved.
- An info note when the provider is External (sends use the External single-email and label-email endpoints).
- Five tab links: Marketing Campaigns, Templates & Builder, Auto Drips, List Verifier, Sender Identities.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Quick Send > Single Email | Opens the single email form | `emails/single`, `emails.send` |
| Quick Send > Bulk Broadcast | Opens the bulk email form | `emails/bulk`, `emails.send` |
| Sender & Domain Identity | Opens the Sender Identities tab | `email-manager?tab=senders`, `emails.view` |
| Analytics & Reports | Opens the email analytics tab | `analytics?tab=email` |
| Email Settings | Opens the Email Settings page | `settings/email`, `settings.view` |
| Tab links | Switch tabs. Unknown tab values fall back to Marketing Campaigns. | `email-manager?tab=...`, `emails.view` |
| Add Address (banner) | Opens Email Settings where the address is saved | `settings/email`, `settings.view` |

### Rules and limits
- `?tab=analytics` redirects to the email analytics page.
- `/email-verifier` redirects to the List Verifier tab.
- The sidebar also has Email Templates and Email Workflows (Auto Drips) links. They are separate screens (Template Library and Automations). This section covers only the five tabs above.
- Reputation guard: sends are paused when, in the last 7 days, the bounce rate is over 5% or the spam complaint rate is over 0.1%. The check starts only after 100 sends in that window. Soft (transient) bounces do not count. Campaigns and bulk emails are blocked; single compose and drip test sends are not.
- The postal address is required by anti-spam law (CAN-SPAM). Sends still work without it, but the footer will be missing the address.

### If something goes wrong
- Each tab shows "Permission emails.send is required..." - the user can view but cannot change anything.
- Red banner "Bulk & campaign emails are paused to protect your sender reputation" - remove bounced or inactive addresses (use the List Verifier) and send only to people who opted in. Sending resumes automatically when the rates drop under the limits.

---

## Marketing > Email Manager > Marketing Campaigns tab
> **Pre-requisites**
> - `emails.view` to see the tab. `emails.send` to save drafts and send. `emails.delete` to delete a campaign.
> - An email provider saved in platform settings.
> - Recipients: pasted emails, or a contact group (tag) with contacts that have email addresses.

**Where:** `/email-manager?tab=campaigns` | **Permission:** `emails.view` | **Controller:** `EmailManager::index`, `campaignsData`, `getGroupEmails`, `saveCampaign`, `sendCampaign`, `deleteCampaign`

Create an HTML email campaign draft on the left and see every email campaign on the right. Sending and deleting happen from the table.

### What you see on the screen
- Left card "Create Campaign Draft" (shown only with `emails.send`; otherwise a warning):
  - Campaign Name (text).
  - Email Subject (text).
  - Select Template (Optional): "Write Custom HTML" or a saved template from the Templates & Builder tab.
  - External Builder ID (External provider only).
  - Email Content: rich editor. The hint shows the tags {{name}} and {{unsubscribe_url}}.
  - Send Mode: "Direct Email Recipients List", plus "External Target Label" (External provider only).
  - Import Customer Group box: a group dropdown (with contact counts), an Add button and a status line ("Auto-loads active emails and filters unsubscribed recipients.").
  - Recipients textarea (comma or line separated).
  - External Label Name field (shown only in label mode).
  - Attach Document / Media (PDF, JPG, PNG, WEBP, XLSX, CSV, DOCX; max 5 MB), with a remove button for the current file.
  - Save Draft and Reset buttons and a message line.
- Right card "Campaign Broadcasts": a count, a Broadcast Hub link (opens the Broadcasts email tab) and a table with the columns Campaign, Status, Sent / Failed and Actions.
  - Campaign cell: name, subject (or "No subject") and an attachment badge.
  - Status badge: Sent, Completed, Failed, Sending, Paused, or "Sent with errors" (status sent with failed recipients). Failed and paused rows show the last error.
  - Actions: View, then Send / Retry / Resume (depending on status), Retry failed, and Delete.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Save Draft | Saves a draft campaign (new or edit). Shows the result message. Reloads the page after success. | `POST email-manager/campaigns`, `emails.send` |
| Reset | Clears the form and the attachment marker | none (client) |
| Add (customer group) | Loads the group's active email addresses into the recipients box and fills the label. Unsubscribed addresses are removed. | `GET email-manager/group-emails/{tagId}`, `emails.view` |
| Remove attachment (x) | Marks the current file for removal on save | sent as `remove_attachment` on save |
| View | Opens the campaign detail page | `campaigns/email/{id}`, `campaigns.view` |
| Send (draft) / Resume (paused) / Retry (failed) | Asks "Send this campaign now?" then sends through the active provider | `POST email-manager/campaigns/{id}/send`, `emails.send` |
| Retry failed (status sent with failed recipients) | Sends again only to recipients who did not receive it yet | `POST email-manager/campaigns/{id}/send`, `emails.send` |
| Delete (trash) | Asks "Delete this campaign?" then deletes the campaign record | `POST email-manager/campaigns/{id}/delete`, `emails.delete` |
| Broadcast Hub | Opens the Broadcasts email tab | `campaigns?channel=email`, `campaigns.view` |

### Step by step
**Task: Create a campaign draft from a group**
1. Type a campaign name and subject.
2. Optionally pick a saved template. Otherwise write the HTML in the editor.
3. Pick a customer group and click Add. Check the recipient count in the message line.
4. Optionally attach a file (max 5 MB).
5. Click Save Draft.

**Task: Send a draft**
1. In the Campaign Broadcasts table, click Send on the draft.
2. Confirm. Wait for the message. The page reloads.

### Rules and limits
- Name and subject: both required.
- Recipients: at least one valid email, unless the mode is label (External only). Email addresses are lower-cased and duplicates are removed.
- Max 100 recipients per campaign. More than 100 gives the error "Max 100 recipients."
- If the recipients box is empty and a group is set, the group's contacts with valid emails are loaded when you save.
- Label-mode sends use the group's contacts at send time. The Add button fills the recipients box at draft time.
- Attachment: max 5 MB. Extensions: pdf, jpg, jpeg, png, webp, xlsx, csv, docx. The file type is checked from its content. SVG and files with executable content are refused. If the campaign has no file, the file of its template is used.
- Send rules (`EmailCampaignService::dispatch`):
  - If the reputation guard is unhealthy, the campaign is set to paused with the reason and the request returns HTTP 409.
  - The status becomes sending, then sent (or failed if nothing was delivered).
  - Recipients on the suppression list are skipped: unsubscribed, hard bounced, spam complainers and addresses the verifier marked invalid. The message says how many were skipped.
  - On a resend, recipients who already have a sent event for this campaign are skipped ("N already received it earlier").
  - The marketing footer is added: an unsubscribe link (or {{unsubscribe_url}}) and the saved postal address.
  - Links are rewritten to the click tracker and an open-tracking pixel is added.
  - The sender is the chosen campaign sender, or the provider default.
- Status after send: sent if at least one email was delivered, otherwise failed. `failed_count` shows the failed recipients.
- Delete removes the campaign record. Email logs are not deleted here.
- Activity log entries: `email_campaign_save`, `email_campaign_send`, `email_campaign_delete` (module `emails`), and `email_campaign_sent` or `email_campaign_failed` from the send.
- Double submit: the send button is disabled while the request runs. The server also refuses a second Send while the campaign is sending ("This campaign is already being sent.", HTTP 409). A campaign stuck in sending for over an hour can be claimed again.

### If something goes wrong
- "Name and subject are required." - fill both fields.
- "Please add at least one recipient email address or import a customer group." - no recipients.
- "Max 100 recipients." - split the list into smaller campaigns.
- "Campaign not found." - it was deleted in another tab.
- Attachment errors: "File exceeds maximum allowed size of 5MB.", "File extension .x is not allowed...", "Invalid file MIME type...", "Security check failed: executable code detected in file content." - pick another file.
- "No active recipients on this campaign (or all unsubscribed)." - every address is suppressed.
- "No contacts with valid email found in customer group / label..." - the group has no valid email.
- "Bulk and campaign emails are paused..." (HTTP 409) - the reputation guard blocked the send.
- A table row shows "Sent with errors" - open the campaign to see the failed recipients and use Retry failed.

---

## Marketing > Email Manager > Templates & Builder tab
> **Pre-requisites**
> - `emails.view` to see the tab. `emails.send` to save templates. `emails.delete` to delete a template.
> - Optional: an external builder ID for External providers.

**Where:** `/email-manager?tab=builder` | **Permission:** `emails.view` | **Controller:** `EmailManager::index`, `saveBuilder`, `uploadImage`, `deleteBuilder`

Reusable HTML email layouts. A saved template can be picked for campaigns, drips, bulk and single compose. This is the same list as the Email Templates channel in the Template Library.

### What you see on the screen
- Left card "Template Designer" (or "Template Preview" without `emails.send`):
  - Template Name (required, max 191).
  - Default Subject Line (max 255).
  - External Builder ID (optional, External only).
  - Email Content editor. Tags: {{name}}, {{email}}.
  - Status select: Active (Ready for Campaigns), Draft (Work in progress), Archived.
  - Default Attachment / Media (max 5 MB). Campaigns that use this template inherit the file.
  - Save Template and Reset buttons and a message line.
- Right card "Saved Template Library": a count, a WhatsApp Templates link, and a table with Template Name (subject and attachment badge), Status badge and Actions (Edit, Delete). An empty state is shown when there are no templates.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Save Template | Creates or updates the template. Page reloads after success. | `POST email-manager/builders`, `emails.send` |
| Reset | Clears the form | none (client) |
| Remove attachment (x) | Marks the file for removal on save | `remove_attachment` on save |
| Edit | Loads the template into the designer | none (client) |
| Delete (trash) | Asks "Delete this builder?" then deletes it | `POST email-manager/builders/{id}/delete`, `emails.delete` |
| WhatsApp Templates | Opens the WhatsApp template library | `templates`, `templates.view` |

### Step by step
**Task: Make a reusable template**
1. Type a name and a default subject.
2. Write the HTML. Use {{name}} where you want the contact's name.
3. Optionally attach a file (max 5 MB).
4. Keep the status Active so it shows in campaign pick lists.
5. Click Save Template.

### Rules and limits
- Name required. Status must be active, draft or archived; any other value is saved as draft.
- The template list shows the newest 100 templates.
- Images inside the HTML are not stored in the template. They are links to images uploaded with the editor (see the editor section).
- Activity log entries: `email_builder_save` (saved) and `email_builder_delete` (deleted).
- Whether a delete changes campaigns that already used the template: not verified in code.

### If something goes wrong
- "Builder name is required." - name empty.
- "Builder not found." - the template was deleted in another tab.
- Attachment errors - see the Marketing Campaigns tab.

---

## Marketing > Email Manager > Auto Drips tab
> **Pre-requisites**
> - `emails.send` to save drips, duplicate them and send test steps. `emails.delete` to delete a drip. `emails.view` to see the tab.
> - Optional: saved email templates to use in steps.

**Where:** `/email-manager?tab=drips` | **Permission:** `emails.view` | **Controller:** `EmailManager::index`, `saveDrip`, `duplicateDrip`, `deleteDrip`, `sendDripStep`

Build a sequence of emails with a delay between steps. The sequences are stored here. The Visual Workflows link opens the Automations screen.

### What you see on the screen
- Left card "Drip Sequence Builder" (or a warning without `emails.send`):
  - Sequence Name (required).
  - Description (optional).
  - Trigger Event: Manual Trigger, On Contact Subscribe, On Contact Tag Added.
  - Trigger Value (for example a tag name).
  - Status: Active (Running), Draft (Paused), Paused, Archived.
  - Sequence Steps with an Add Step button. Each step has Subject, Delay h (hours), a Builder select ("HTML only" or a saved template), a remove (x) button and an HTML content editor.
  - Save Drip and Reset buttons and a message line.
- Right card "Configured Drip Sequences": a count, a Visual Workflows link and one card per sequence with name, status badge, trigger, target value, description, Edit and Delete buttons, and a timeline of steps. Each step shows "Step N", the delay ("+Nh"), the subject and a Test Send button.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Add Step | Adds an empty step row | none (client) |
| Remove step (x) | Removes the row before saving | none (client) |
| Save Drip | Saves the sequence and replaces all its steps | `POST email-manager/drips`, `emails.send` |
| Reset | Clears the form and shows one empty step | none (client) |
| Edit (on a sequence) | Loads the sequence and its steps into the builder | none (client) |
| Delete (on a sequence) | Asks "Delete this drip?" then deletes it and its steps | `POST email-manager/drips/{id}/delete`, `emails.delete` |
| Test Send (on a step) | Asks for an email address and sends that step to it once | `POST email-manager/drips/send-step`, `emails.send` |
| Visual Workflows | Opens the Automations screen for drips | `automations?channel=email` |

The duplicate route `POST email-manager/drips/{id}/duplicate` (`emails.send`) exists in the routes, but no button for it was found in the views read.

### Step by step
**Task: Build a 3-step sequence**
1. Type a name and choose a trigger.
2. Click Add Step three times. For each step type the subject, the delay in hours, and a builder or HTML.
3. Set the status to Active.
4. Click Save Drip.

**Task: Test one step**
1. Click Test Send on the step.
2. Type the address and confirm. The step is sent once to that address.

### Rules and limits
- Name required. Trigger must be manual, on_subscribe or on_tag (otherwise manual). Status must be draft, active, paused or archived (otherwise draft).
- A step needs a subject, or it is skipped. Delay is zero or more hours.
- Saving replaces all steps in one database transaction. Steps are numbered 1, 2, 3 in order.
- A step needs HTML content or a builder. Otherwise the test send fails with "Step has no HTML content or builder."
- Test Send checks the suppression list (unsubscribed, bounced, complained, verifier-invalid). A suppressed address is not sent and the message says why.
- Test Send adds the marketing footer and sends through the active provider. It is not blocked by the reputation guard. It writes an email log of kind `drip`.
- Activity log entries: `email_drip_save`, `email_drip_delete`, `email_drip_step_sent` or `email_drip_step_failed`.
- Not verified: I did not find code that sends drip steps automatically when the trigger fires. Only Test Send is wired on this screen.

### If something goes wrong
- "Drip name is required." - name empty.
- "Drip not found." / "Drip step not found." - the record was deleted or the step does not belong to the drip.
- "Valid recipient email required." - the test address is not valid.
- "Step has no HTML content or builder." - add content to the step.
- "Skipped: ... so this drip email was not sent." - the address is on the suppression list.

---

## Marketing > Email Manager > List Verifier tab
> **Pre-requisites**
> - `emails.view` to see the tab. `emails.send` to run a check.

**Where:** `/email-manager?tab=verifier` (also `/email-verifier`) | **Permission:** `emails.view` (run needs `emails.send`) | **Controller:** `EmailManager::verifyEmails`, `EmailVerifier`

Checks a list of email addresses for syntax, disposable domains and mail-domain DNS records. It does not contact the mailbox.

### What you see on the screen
- Left card "Email List Verifier": an info note, the box "Enter Email Addresses (Max 50 at once)" and a Run Instant Verification button.
- Right card "Verification Results": a table with Email Address, Status (valid, risky or invalid), Syntax tick, MX Record tick and Disposable (Yes (Burner) or No). The table first shows the 50 newest saved results.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Run Instant Verification | Checks the addresses in the box and saves each result | `POST email-manager/verify`, `emails.send` |

### Step by step
**Task: Clean a list before a campaign**
1. Paste addresses. Separate them with new lines, commas, semicolons or spaces.
2. Click Run Instant Verification.
3. Read the results. Remove invalid addresses from your groups or leave them out of the recipients box.

### Rules and limits
- Only the first 50 unique addresses are checked. Extra addresses are ignored without an error message.
- Checks:
  - Syntax: must be a valid email format.
  - Disposable: the domain is in the built-in list of disposable domains.
  - MX: the domain has an MX record (or an A record as fallback).
- Status: invalid when the syntax is wrong or the domain has no mail record. Risky when the domain is disposable. Valid otherwise.
- Each result is saved (new or updated by address).
- Invalid addresses are blocked from campaigns and bulk sends. Single email sends do not use this check.
- The on-screen text says the tool keeps the bounce rate under 2%. No code enforces a 2% rule. The enforced limit is 5% (reputation guard).
- No activity log entry is written for a verification run.

### If something goes wrong
- "Provide at least one email." - the box is empty.
- Every address shows invalid - check for typos or missing domains.
- A valid-looking address still bounces later - the check only tests the domain, not the mailbox. Bounces come from the SES bounce feed.

---

## Marketing > Email Manager > Sender Identities tab
> **Pre-requisites**
> - `emails.view` to see the tab. `emails.send` to add, edit or check identities. `emails.delete` to remove them.
> - For Amazon SES: credentials saved in platform settings. The domain setup form appears only then.
> - For External: a verified sender or domain in the External dashboard.

**Where:** `/email-manager?tab=senders` | **Permission:** `emails.view` | **Controller:** `EmailManager::saveSender`, `deleteSender`, `sesConfigure`, `sesCheck`, `sesAddSender`, `sesDefaultSender`, `sesBounceStatus`

Lists the From addresses and domains used for sending. For Amazon SES, it also sets up new domains and shows the DNS records to publish. The SES sender form and the bounce tracking card are on the Email Settings page.

### What you see on the screen
- For Amazon SES with credentials: a card "Configure New Email (Amazon SES)" with Domain Name (required), From Email, From Name, DMARC Policy (none, quarantine, reject) and a Start Setup & Get DNS Records button.
- A card "Manual Identity Record" (SES) or "Sender & Domain Identity" (others) with: Identity Type (Single Sender Email Address or Full Domain), Display Name / Label (required), From Email Address, Domain Name, External ID (External only), Verification Status (Pending, Verified and Active, Failed / Rejected, Disabled), DNS Notes, a "Set as default sender identity" checkbox, Save Identity and Reset.
- Card "Configured Identities": a count and a table with Type, Identity Name (with Default badge), Email / Domain, Provider / ID (Amazon SES badge or External ID), Status and Actions.
  - Amazon SES domain rows: DNS (opens the DNS records dialog), Check (re-checks with AWS) and Del. No Edit button.
  - Amazon SES sender rows and all other rows: Edit and Del.
- DNS dialog: domain, status summary (Domain, DKIM, MAIL FROM), the record table with copy buttons, next steps, the last check time, Check Verification and Close.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Start Setup & Get DNS Records (SES) | Registers the domain with Amazon SES and shows the DNS records | `POST email-manager/ses-identities`, `emails.send` |
| Save Identity | Creates or updates a sender or domain row | `POST email-manager/senders`, `emails.send` |
| Reset | Clears the form | none (client) |
| Edit | Loads a row into the form (not for SES domain rows) | none (client) |
| DNS (SES domain) | Opens the DNS dialog with the records saved at setup | none (client) |
| Check (SES domain) | Asks AWS for the current status and checks live DNS | `POST email-manager/ses-identities/check`, `emails.send` |
| Check Verification (in DNS dialog) | Same as Check | `POST email-manager/ses-identities/check`, `emails.send` |
| Del | Asks "Delete this record?" then deletes the row from this app only | `POST email-manager/senders/{id}/delete`, `emails.delete` |

### Step by step
**Task: Add a domain on Amazon SES**
1. Make sure SES credentials are saved (see Email Settings).
2. Enter the domain (no http or www). Optionally enter a From email and name. Pick a DMARC policy.
3. Click Start Setup & Get DNS Records.
4. Publish the shown DNS records at your DNS provider.
5. Click Check until the status is verified. AWS can take up to 72 hours.

**Task: Add a sender manually (non-SES)**
1. Pick Identity Type. Enter the name and the email (or the domain).
2. Pick the status. Tick "Set as default sender identity" if needed.
3. Click Save Identity.

### Rules and limits
- Manual save: name required. Sender type needs an email. Domain type needs a domain. Type must be sender or domain; status must be pending, verified, failed or disabled.
- Default: only one default per type and purpose. Setting a new default clears the old one.
- SES domain rows: DNS records, status and type are owned by AWS, so manual saves do not change them.
- Setup: domain must be a valid domain. From email must belong to the domain. Name max 120 characters. DMARC policy must be none, quarantine or reject. The MAIL FROM subdomain defaults to "bounce".
- Deleting a row here does not delete the identity in AWS. The SES default sender is cleared if this row was the default.
- Activity log entries: `email_sender_created`, `email_sender_updated`, `email_sender_deleted`.

### If something goes wrong
- "Name is required." / "Sender email is required." / "Domain is required." - fill the field.
- "Amazon SES is not configured. Save the AWS Access Key, Secret Key and Region in Settings first." - the platform admin must save credentials.
- "A valid domain is required (e.g. example.com)." - remove http, www or a trailing slash.
- "Domain is not configured. Call POST /api/v1/email/identities first." - the domain row is missing. Run setup again. (The message names an API route.)
- Status stays pending - publish the DNS records exactly as shown, then Check.
- "Saved. Verify this Sender/Domain in External Dashboard for delivery." - the External message after a manual save.
## Marketing > Email Manager > Email Editor (image upload, attachments, personalization, AI)
> **Pre-requisites**
> - `emails.send` to upload images and attach files. AI writing needs `emails.send`, `templates.create` or `automations.edit`, and an AI provider configured in settings.
> - Attributes (for `{{attributes.key}}` tags) come from the contact attribute list.

**Where:** the rich editor on Marketing Campaigns, Templates & Builder, Auto Drips (step HTML), Single Email, Bulk Email and the Templates (email) editor | **Permission:** `emails.send` | **Controllers:** `EmailManager::uploadImage` (`email-manager/upload-image`), `Emails::aiWrite` (`emails/ai-write`), `Media::emailImage` (public image link)

The same editor is used on every email screen. It has a toolbar, a variable menu for personalization, and a Write with AI drawer. Images are hosted on this server and inserted as links.

### What you see on the screen
- Toolbar: Style, Bold, Italic, Underline, Strikethrough, Clear, Font name, Font size, Color, Bulleted and numbered lists, Paragraph, Table, Link, Picture, Horizontal line, Code view, Undo and Redo.
- Variables menu (dropdown, "Variable"): First name `{{first_name}}`, Full name `{{name}}`, Email `{{email}}`, Mobile `{{mobile}}`, and one `{{attributes.<key>}}` item per contact attribute.
- Write with AI button (only when AI is configured). It opens a drawer with: brief (up to 2000 characters), Tone (Friendly, Professional, Promotional, Urgent, Formal), Language (English, Marathi, Hindi) and a Generate button.
- Attachment input (on the screens that have one) with a remove control.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Picture (toolbar) > pick file | Uploads an image and inserts its public link into the content. The link is shown in a message. | `POST email-manager/upload-image`, `emails.send` |
| Link, Table, Font and other toolbar items | Formatting only (client) | none |
| Variable item | Inserts the tag at the cursor in the content or subject | none (client) |
| Write with AI > Generate | Writes a subject and HTML from the brief. Asks before it replaces the current subject and content. | `POST emails/ai-write`, `emails.send` (or `templates.create` or `automations.edit`) |
| Attach file / remove (x) | Chooses or removes the file for the send or the template | sent with the form |

### Step by step
**Task: Add a picture to an email**
1. Click the Picture button in the toolbar and choose a file.
2. Wait for the message "Image added. Link: ...". The image is inserted.

**Task: Use personalization**
1. Put the cursor where the name goes.
2. Open Variable and pick First name or Full name.

**Task: Draft with AI**
1. Click Write with AI.
2. Type the brief, pick the tone and language, and click Generate.
3. Confirm the replace prompt. Check and edit the result before sending.

### Rules and limits
- Images: max 2 MB. Allowed types JPG, JPEG, PNG, GIF and WEBP (both the file extension and the MIME type are checked). Files are saved on the server and served publicly from `email-image/{file}`. Images are never embedded as base64. Activity log entry `email_image_upload`.
- Attachments: max 5 MB. Allowed extensions PDF, JPG, JPEG, PNG, WEBP, XLSX, CSV and DOCX. The MIME type is checked from the file content, SVG is refused, and files containing executable code are refused.
- Personalization at send time: missing name becomes "Customer". First name is the first word of the name. A tag written in capitals gives an upper-case value. `{{email}}` is the recipient address. `{{mobile}}` is the contact's mobile. `{{attributes.key}}` gives the contact's attribute value. Unknown tags are left as they are.
- Unsubscribe: `{{unsubscribe_url}}` is replaced by the signed unsubscribe link. If the tag is missing, a footer with the link is added at the bottom.
- AI drafts are not sent automatically. The AI endpoint returns an error when the brief is empty or longer than 2000 characters, and when AI is not configured.
- Activity log entry for an AI draft: `generate` in module `emails`.

### If something goes wrong
- "No valid image uploaded." / "Image exceeds the 2MB limit." / "Only JPG, PNG, GIF or WEBP images are allowed." - pick a smaller or supported image.
- "Upload failed. Please try again." - a server write error. Try again.
- "File exceeds maximum allowed size of 5MB." and the other attachment messages - see the Marketing Campaigns tab.
- "Describe the email in up to 2000 characters." - shorten the brief.
- "You do not have permission to write emails." - the user lacks the permission listed above.
- The AI button is missing - AI is not configured for this account.

---

## Marketing > Email Manager > Single Email (Quick Send)
> **Pre-requisites**
> - Permission `emails.send`.
> - An email provider saved in platform settings (SMTP, SendGrid, Amazon SES or External).
> - Optional: a saved email campaign name, if you want it on the send.

**Where:** `/emails/single` (also `/emails/send` on GET) | **Permission:** `emails.send` | **Controller:** `Emails::single` (page), `Emails::sendSingle` (POST `emails/send`)

Sends one email to one address through the active provider. Use it for a quick message, a test or a one-off reply.

### What you see on the screen
- Header: Back button (to Email Manager).
- A "Send via <provider>" badge.
- To (required email address). It is pre-filled with the sender address of the provider, or the current user's email, or a built-in fallback address.
- Campaign name (Optional): a select with "Select Campaign (Optional)", the built-in app-direct name, the email campaigns you have, and "Custom" (shows a text box).
- Subject (required).
- Message (required), a rich editor with personalization tags.
- Attach Document / Media (optional, max 5 MB).
- Footer buttons: Cancel and Send via <provider>. A result message appears under the form.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Back / Cancel | Returns to Email Manager | `email-manager`, `emails.view` |
| Send via <provider> | Sends the email. The button is disabled while sending. | `POST emails/send`, `emails.send` |
| Clear file (x) | Removes the selected attachment | none (client) |

### Step by step
**Task: Send one email**
1. Check the To address, or type a new one.
2. Optionally pick a campaign name for reporting.
3. Type the subject and the message.
4. Optionally attach a file.
5. Click Send via <provider>.

### Rules and limits
- To: must be a valid email address. Subject and message (text, not only tags) are required.
- Suppression check: if the address unsubscribed, hard bounced or complained, the send is skipped with "Skipped: ... so this email was not sent." (HTTP 422). The verifier list is not checked here.
- The reputation guard does not block single sends.
- No marketing footer or tracking is added to single sends. The message goes out as you wrote it.
- If you type a campaign name, it becomes the saved default campaign name for later sends (a side effect on the provider's settings).
- Activity log entries: `email_send` or `email_send_failed` (module `emails`). An email log of kind `single` is saved.

### If something goes wrong
- "Please fix the form errors." with field messages - follow the message under each field.
- "Skipped: ... so this email was not sent." - the address is suppressed. Remove the suppression only by the recipient's own action or the provider's bounce list; the app does not offer an unsuppress button.
- Provider messages (for example authentication or sender errors) are shown as they come from the provider.

---

## Marketing > Email Manager > Bulk Email (Quick Send)
> **Pre-requisites**
> - Permission `emails.send`.
> - An email provider saved in platform settings.
> - Recipients: contacts with email addresses, pasted addresses or a customer group.
> - Reputation guard healthy (see the Email Manager overview).

**Where:** `/emails/bulk` | **Permission:** `emails.send` | **Controller:** `Emails::bulk` (page), `Emails::sendBulk` (POST `emails/bulk`)

Sends one email to many people in one go, up to 100 per send. It uses the same provider as campaigns, but it is not saved as a campaign record.

### What you see on the screen
- Header: Back button.
- Title "Bulk Email Dispatcher" and a badge "Max 100 / batch".
- Step 1, audience: a mode switch with two pills, Recipients (pick contacts) and Customer Group (label).
  - Recipients mode: a "1. Filter by Group" dropdown (All Groups with counts), a "2. Select Contacts" multi-picker with a search box, a Select all checkbox, Visible, Clear and Done buttons, and selected-contact chips (up to 20 shown, then "+N more"). A paste box also accepts addresses.
  - Customer Group mode: a "Choose a Customer Group" dropdown and a load action.
- Step 2, content: a type switch (Campaign or Template). Campaign: an optional campaign name select (same list as single) or Custom. Template: a select of saved email templates (filling the subject).
- Subject (required), Message (required, rich editor), Attach file (optional, 5 MB).
- Buttons: Cancel, Reset Form (link style), Send bulk (Send bulk email now?).

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Mode pills (Recipients / Customer Group) | Switch how recipients are chosen | none (client) |
| Filter by group | Narrows the contact picker to one group | none (client) |
| Select all / Visible / Clear / Done | Select or clear contacts in the picker | none (client) |
| Customer group load | Loads the group's addresses for sending | `GET email-manager/group-emails/{tagId}`, `emails.view` |
| Template select | Loads the template's subject and content | none (client) |
| Send bulk | Confirms, then sends to the chosen recipients | `POST emails/bulk`, `emails.send` |
| Reset Form | Clears the form | none (client) |
| Cancel | Returns to Email Manager | `email-manager` |

### Step by step
**Task: Send to a customer group**
1. Choose the Customer Group mode.
2. Pick the group and load it.
3. Type subject and message. Optionally attach a file.
4. Click Send bulk and confirm "Send now".

**Task: Send to selected contacts**
1. Stay in Recipients mode. Tick contacts or use Visible.
2. Check the chip count is 100 or less.
3. Type subject and message, then Send bulk and confirm.

### Rules and limits
- Subject and message are required.
- Recipients mode: at least one valid address and at most 100 (more gives "Maximum 100 recipients per bulk send."). Addresses come from the paste box, selected contacts and the chosen group, lower-cased and de-duplicated.
- Customer Group mode: for Amazon SES, SMTP and SendGrid, the group's addresses are resolved and checked against the same 100 limit. For External, the group label is passed to the provider.
- The reputation guard runs first. If sending is paused, the response is HTTP 409 with the reason.
- Suppression filter: unsubscribed, bounced, complained and verifier-invalid addresses are removed. If all are removed, nothing is sent. Skipped addresses are listed in the message.
- The marketing footer (unsubscribe link and postal address) is added to the message.
- Bulk sends are not saved as campaigns and are not tracked for opens or clicks (the tracking code is in the campaign path only).
- The campaign name (if any) becomes the saved default campaign name.
- Activity log entries: `email_send` or `email_send_failed`. An email log of kind `bulk` is saved with each recipient's send result.

### If something goes wrong
- "Subject is required." / "Message body is required." - fill the fields.
- "Add at least one valid recipient email..." - no valid address.
- "Maximum 100 recipients per bulk send." - split the list.
- "No contacts with valid email found in group/label ..." - the group has no valid address.
- "Nothing sent: all recipients were skipped - ..." - every address is suppressed.
- HTTP 409 "Bulk and campaign emails are paused..." - wait for the rates to recover, or clean the list with the List Verifier.

---

## Marketing > Email Manager > Open and Click Tracking (public endpoints)
> **Pre-requisites**
> - Email campaigns sent through the campaign code (Email Manager campaigns and Broadcast email campaigns). Single and bulk sends do not add tracking.
> - The app's public URL must be reachable from the recipient's mail client.

**Where:** `/emails/track/open/{logId}` (open pixel), `/emails/track/click/{logId}` (link redirect) | **Permission:** none (public) | **Controller:** `Emails::trackOpen`, `Emails::trackClick`

There is no screen for this. The app adds these links and images to the campaign email, and records what the recipient does.

### What happens
- Open: the email contains a 1x1 transparent image. When it loads, the open count goes up for the send log and for the recipient.
- Click: the links in the campaign HTML are replaced by signed tracking links (the link types the code skips are left as they are). The click is counted, then the visitor is sent to the original address.

### Rules and limits
- A link is followed only if it is a valid http or https address and its signature matches the send log and the address. Otherwise the visitor is sent to the app's home page (no open redirect).
- Open and click counts go to the send log, and each recipient's event is recorded when the recipient's address and tenant key are in the link. An unknown tenant key records nothing.
- Images are served with no-cache headers so every open is counted.
- Tracking never breaks the image or the redirect: errors are ignored.
- Mail clients that block images or prefetch links can change the numbers. Treat opens as an estimate.

### If something goes wrong
- Opens stay at zero - the mail client blocked images, or the email was sent without tracking (single or bulk).
- A click lands on the home page instead of the target - the link was altered or its signature no longer matches.

---

## Marketing > Email Manager > Unsubscribe Page (public)
> **Pre-requisites**
> - A signed unsubscribe link. Every marketing email with the footer has one.

**Where:** `/emails/unsubscribe` (GET shows the confirmation, POST unsubscribes) | **Permission:** none (public) | **Controller:** `Emails::unsubscribe`

The page a recipient sees after clicking "unsubscribe" in a marketing email. It also handles one-click unsubscribes from mail apps.

### What you see on the screen
- Confirm page: heading, a short text, a "Yes, unsubscribe me" button (red), and "Changed your mind? Just close this tab."
- Done page: a confirmation text that you can close the tab.
- Invalid page: the link is invalid or has expired.
- Error page: "We could not process your request right now. Please try again in a few minutes."
- The sender name shown on the page comes from the From name (or the app name).

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Yes, unsubscribe me | Records the unsubscribe for this address | `POST emails/unsubscribe` (signed) |
| One-click unsubscribe (mail app) | Same POST, sent by the mail app with List-Unsubscribe=One-Click. Returns JSON. | `POST emails/unsubscribe` |

### Rules and limits
- The link needs the address, a valid signature and the tenant key. A link with a bad or missing signature shows the invalid page (JSON 400 for one-click or JSON requests).
- A GET never unsubscribes, so email scanners that open links do not unsubscribe people.
- A recipient who is already unsubscribed is shown the done page.
- The campaign ID in the link is saved with the unsubscribe reason ("Unsubscribe link (confirmed)" or "One-click unsubscribe (mail app)") and the IP address.
- Activity log entry: `email_unsubscribed` (module `emails`), written only for a new unsubscribe.
- Unsubscribed addresses are removed from every campaign, bulk and drip send, and from group loads.

### If something goes wrong
- Invalid page - the link was copied wrongly or came from another installation. Ask the sender for a new email.
- Error page - try again later. Nothing was recorded.

---

## Marketing > Email Settings
> **Pre-requisites**
> - Permission `settings.view` to open the page. The client user can open it even though the rest of Settings is managed by the platform admin.
> - Permission `settings.edit` to save the postal address.
> - Permission `emails.send` to add domains, add senders, make a default sender, check status or connect bounce tracking.
> - Provider and Amazon SES credentials (access key, secret key, region) are saved by the platform admin in platform settings. The client Settings page is no longer available (`/settings` redirects to the dashboard).

**Where:** `/settings/email` | **Permission:** `settings.view` | **Controller:** `Settings::email` (page), `Settings::save` (postal address, section `email_compliance`)

Setup for Amazon SES: domains, DNS records, sender addresses, bounce tracking, the postal address for the footer, and reputation status.

### What you see on the screen
- Warning if the active provider is not Amazon SES, with a Change Provider link. The link opens `settings#tabEmail`, which the client cannot use (it redirects to the dashboard).
- Warning if SES credentials are missing. Add Credentials link (same issue).
- Compliance banner (reputation pause and postal address hint).
- Setup progress: four steps (Connect AWS, Add domain, Publish DNS, Default sender) with a tick when done.
- Overview cards: Email Provider (region and Connected state), Sending Domains (verified out of total), Sender Emails (count), Default From (Primary and Promotional addresses).
- Bounce & Delivery Tracking card: state badge (Connected, Waiting for Amazon confirmation, Webhook not subscribed, Saved - check status, Not connected), the webhook URL, a warning if the address is not public https, Check status and Connect / Reconnect.
- Marketing Email Footer card: Business postal address textarea (max 500) and Save Address.
- Sending Domains table: Domain (with MAIL FROM), Status, Domain / DKIM status, MAIL FROM status, Last Checked, Actions (DNS, Check, Remove).
- Sender Emails table: From Name, Email, Domain, Use (Primary or Promotional), Status, Default (Make default link), Actions (Remove).
- Dialogs: Add Sending Domain, Add Sender Email, and the DNS records dialog.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Provider & Credentials (header) | Points to provider settings. Not usable by a client user (see the warning above). | `settings#tabEmail` (redirects to dashboard for clients) |
| Add Domain (header and cards) | Opens the Add Sending Domain dialog | `emails.send` (only when SES is ready) |
| Continue & Get DNS Records | Registers the domain with Amazon SES and shows the DNS records | `POST email-manager/ses-identities`, `emails.send` |
| Add Sender (card) | Opens the Add Sender Email dialog (needs a domain first) | `emails.send` |
| Save sender (in dialog) | Adds a From address on a verified domain | `POST email-manager/ses-senders`, `emails.send` |
| Make default | Sets the sender as the default Primary or Promotional From address | `POST email-manager/ses-senders/{id}/default`, `emails.send` |
| DNS | Opens the DNS dialog (records saved at setup) | none (client) |
| Check (domain) and Check Verification (dialog) | Refreshes the domain status with AWS and live DNS | `POST email-manager/ses-identities/check`, `emails.send` |
| Remove (domain or sender) | Asks "Remove ...?" then removes it from this app only (the AWS identity stays) | `POST email-manager/senders/{id}/delete`, `emails.delete` |
| Check status (bounce card) | Asks AWS whether the webhook subscription is confirmed | `GET email-manager/ses-bounce-tracking`, `emails.view` |
| Connect / Reconnect (bounce card) | Creates the SNS topic, subscribes the webhook, creates two SES configuration sets and their event rules | `POST email-manager/ses-bounce-tracking`, `emails.send` |
| Check DNS (Receive Replies card) | Shows receiving status, reply address and whether the MX record is live | `GET email-manager/ses-inbound`, `emails.view` |
| Set up / Update (Receive Replies card) | Checks the sub-domain belongs to this client and is verified, adds this client's SES receipt rule (SNS action to the bounce topic); campaign replies then arrive in Team Inbox > Email | `POST email-manager/ses-inbound`, `emails.send` |
| Turn off (Receive Replies card) | Deletes this client's receipt rule; received chats stay | `POST email-manager/ses-inbound/delete`, `emails.delete` |
| Save Address | Saves the postal address shown in the footer | `POST settings/save` (section `email_compliance`), `settings.edit` |

### Step by step
**Task: Set up a sending domain**
1. Ask the platform admin to save the SES access key, secret key and region.
2. Click Add Domain. Enter the domain only. Optionally enter a From email and name. Pick a DMARC policy.
3. Click Continue & Get DNS Records.
4. Open DNS and publish every record at your DNS provider (DKIM, MAIL FROM, SPF, DMARC as shown).
5. Click Check until the domain shows verified.

**Task: Add a From address and set the default**
1. Click Add Sender. Enter the From name and email (the domain must be verified).
2. Choose Primary (system, automation and test mail) or Promotional (campaigns, bulk and drips).
3. Save, then click Make default if it is not the default.

**Task: Connect bounce tracking**
1. Open this page from the live https address (not localhost).
2. Click Connect. Wait for Amazon to confirm the webhook. Click Check status.

**Task: Save the postal address**
1. Type the full postal address in the box (max 500 characters).
2. Click Save Address. Every marketing email footer uses it.

### Rules and limits
- Domain: a valid domain without http or www. From email must belong to the domain. MAIL FROM subdomain defaults to "bounce". DMARC policy: none, quarantine or reject. Name max 120 characters.
- Sender: name required (max 120). Email must be valid and on a verified domain. Purpose must be Primary or Promotional.
- Default: one default per purpose. Making a sender default also writes it as the SES From address for that purpose.
- Bounce tracking connect: requires a public https address for the webhook (the app's public URL), a saved access key and secret key. It creates the SNS topic named from the tenant key, subscribes the webhook, creates a primary configuration set and a marketing configuration set (name ends with "-marketing"), and adds event rules for Delivery, Bounce and Complaint.
- Bounce events handled by the webhook: a permanent bounce adds the address to the suppression list. A soft bounce is only recorded. A complaint adds the address to the suppression list. A delivery is recorded.
- Reputation guard: campaigns and bulk sends pause when the bounce rate is over 5% or the complaint rate is over 0.1%, after at least 100 sends in the last 7 days.
- Postal address: stored as the "email_company_address" setting. Client users can save only this address, and only with `settings.edit`. The view shows it read-only without that permission.
- Test email (`settings/test-email`) is not on this page; it is a platform settings action.
- Activity log entries: `ses_bounce_tracking_connected`, `email_sender_default`, `email_sender_created`, `email_sender_deleted`.

### If something goes wrong
- "Amazon SES is not configured. Save the AWS Access Key, Secret Key and Region in Settings first." - the platform admin must save credentials.
- "Bounce tracking needs a public HTTPS address so Amazon can reach the app..." - open the page from the live https site.
- Permission message on connect such as "...sns:CreateTopic..." - the AWS IAM user lacks that permission. Add it in AWS and try again.
- "Domain is not configured..." when adding a sender - set up the domain first.
- "Pick another sender or use Default." (campaign sender select) - the sender is not verified any more.
- Bounce card says "Webhook not subscribed" - click Reconnect.
- The footer address warning stays - save the postal address.
## Marketing > Template Library > WhatsApp Templates
> **Pre-requisites**
> - Permission `templates.view` to open the page. `templates.sync` for the sync (and the automatic sync on open). `templates.create` to create a template. `templates.delete` to delete one. `chat.send`, `templates.sync` or `templates.create` to send a test.
> - A WhatsApp provider saved in platform settings. For Meta: the WhatsApp Business Account (WABA) ID and Phone Number ID. For External: the External credentials.

**Where:** `/templates` (WhatsApp is the default channel) | **Permission:** `templates.view` | **Controller:** `Templates::index` (list), `Templates::sync` (sync)

Shows every WhatsApp message template known to this app, with its approval status. Templates are created here and sent to the provider for approval. Only APPROVED templates can be used in campaigns or sent as a test.

### What you see on the screen
- Header buttons: Create template (needs `templates.create`) and a Sync button (needs `templates.sync`). The sync button label depends on the provider.
- Channel tabs: WhatsApp Templates (this page) and Email Templates (`templates?channel=email`).
- Status tiles: one tile per status with its count. Clicking a tile filters the list by that status.
- View switch: Card (default) and Grid.
- Filter bar: search box (name, body or footer), Status select, Category select, Language select, a Reset filters button, and a row of active filter chips.
- Card view: one card per template with name, status, category, language and a body preview. Each card has Preview, Details and (for approved templates) Send Test.
- Grid view: a table "All templates" with Name (link to details), Language, Category, Status, Variables, Last Synced, View and Send Test.
- Empty state with "Create template" and "Sync templates" buttons when nothing matches.
- Preview dialog (title, header, body, footer).
- Send Test dialog: recipient phone, one input per variable, an error box and Send Test.
- A background sync runs each time the page opens (see Rules).

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Create template | Opens the create form | `templates/create`, `templates.create` |
| Sync templates | Pulls the latest templates and statuses from the provider. Shows the result message. | `POST templates/sync`, `templates.sync` |
| Status tile | Filters by that status (client-side highlight and server filter) | `templates?status=...`, `templates.view` |
| Card / Grid switch | Changes the layout | none (client) |
| Search, Status, Category, Language filters | Filter the list. The controller reads the status from the URL (`?status=`). How the Category and Language selects behave is not verified in the code read. | `templates`, `templates.view` |
| Reset filters / Clear filters | Clears all filters | none (client) |
| Preview | Opens the preview dialog with the template content | `GET templates/{id}/preview`, `templates.view` |
| Details / View | Opens the template details page | `templates/{id}`, `templates.view` |
| Send Test (approved only) | Opens the Send Test dialog for this template | `GET templates/{id}/preview` then `POST templates/{id}/send-test` |
| Send Test (dialog submit) | Sends the template to the phone number with the variables | `POST templates/{id}/send-test`, `templates.sync` or `chat.send` or `templates.create` |

### Step by step
**Task: Sync and check approval status**
1. Open Template Library. The page syncs automatically when it opens (if you have `templates.sync`).
2. To sync again, click the sync button. Read the message: how many were synced, and whether any were disabled.
3. Click a status tile to see the templates in that status (for example APPROVED).

**Task: Send a test message**
1. On an APPROVED card, click Send Test.
2. Enter the recipient phone number (digits, with country code).
3. Fill in each variable (the example text is the placeholder).
4. Click Send Test. The dialog closes on success.

### Rules and limits
- Meta: only templates of the active WABA are shown. Older rows from other WABAs are hidden.
- Auto-sync on open: runs when the page opens and the user has `templates.sync`. If anything changed, the page reloads once (a session flag prevents a loop). If nothing changed, a message says the templates are up to date.
- Sync: templates missing from the provider are marked disabled ("Disabled N not returned by provider"). A message also says whether the hello_world sample template exists. Activity log entry: `sync` (module `templates`).
- Only APPROVED templates can be sent as a test. The server refuses any other status.
- A test recipient that is opted out (STOP) or blocked is refused with a policy message.
- Activity log entry for a test: `send_test`.
- The sync and the status tiles show statuses as Meta or External report them (for example PENDING, APPROVED, REJECTED, PAUSED, DISABLED).

### If something goes wrong
- Sync fails with the provider's message (for example a missing Phone Number ID or access token). Fix the provider settings (platform admin) and sync again.
- "Only APPROVED templates can be sent. Current status: ..." - wait for Meta approval or sync again.
- "Recipient phone number is required." - type the number.
- "Policy blocked: ... Contact opted out ..." - the contact opted out (STOP) and cannot receive messages.
- "Phone Number ID is not configured for this customer." - save the Phone Number ID in platform settings.
- The list is empty after a WABA change - the rows belong to another WABA. Sync to load the current account.

---

## Marketing > Template Library > Create Template
> **Pre-requisites**
> - Permission `templates.create`. Header uploads also need `templates.create` or `chat.send`.
> - A saved WhatsApp provider. For Meta, a valid WABA ID in settings (the page says so).

**Where:** `/templates/create` | **Permission:** `templates.create` | **Controller:** `Templates::create` (page), `Templates::store` (submit `POST templates`), `Templates::uploadHeaderMedia` (`POST templates/header-media`)

A step-by-step form that builds a message template and sends it to the provider for Meta approval. A live preview shows the message as the customer will see it.

### What you see on the screen
- Header: Back button.
- Step 1 (basics):
  - Category cards: Marketing, Utility, Authentication, each with a short description.
  - Template Type: Default or Carousel (Carousel is for Marketing only).
  - Template Name: lowercase letters, numbers and underscores (the field cleans other characters as you type). The counter goes to 512.
  - Language select: English (en_US), Hindi (hi), Marathi (mr), Gujarati (gu), Kannada (kn), Tamil (ta), Telugu (te), Malayalam (ml), Bengali (bn).
  - Next (disabled until category, name, type and language are set). A summary panel lets you change category, type and language.
- Step 2 (message, default type):
  - Header Type: None, Text, Image, Video, Document.
  - Header Text (max 60) when Text is chosen.
  - Header Media: Choose File (or Use media URL instead, with a Sample Media URL box) for Image, Video or Document.
  - Body (required, max 1024): formatting buttons Bold, Italic, Strikethrough; Add variable (inserts the next {{n}}); sample text boxes, one per variable.
  - Footer (max 60).
  - Buttons: Add Button (up to 10) and Add "Stop promotions" opt-out (Marketing only, a quick reply button).
  - Each button: type (Quick Reply, Visit Website, Call Phone Number), Button Text (max 25), URL or phone fields, URL example.
  - Authentication (instead of body): Code expires after (1 to 90 minutes), Copy code button text (max 25, default "Copy code"), Add security recommendation (ticked by default).
- Step 2 (carousel): Carousel Cards (2 to 10). Each card: media type (Image or Video), a media sample (Upload or URL), Card Body (optional, max 160), CTA type (No CTA, Visit Website, Call Phone), CTA Text (max 25), CTA URL, CTA URL example, CTA Phone. Add Card and Remove buttons.
- Message Preview panel on the right (updates as you type).
- Footer buttons: Back and Submit to <provider>.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Category card | Sets the category (Marketing, Utility or Authentication) | none (client) |
| Next / Back | Moves between steps | none (client) |
| Choose File / drop zone (header or card) | Uploads a sample file. Shows the upload status. | `POST templates/header-media`, `templates.create` or `chat.send` |
| Use media URL instead | Shows the sample URL box | none (client) |
| Add variable | Inserts the next {{n}} into the body | none (client) |
| B / I / S buttons | Formats the body text in the preview | none (client) |
| Add Button / Add "Stop promotions" opt-out | Adds a button row (max 10) | none (client) |
| Remove (button or card) | Removes that row | none (client) |
| Add Card | Adds a carousel card (max 10) | none (client) |
| Submit to <provider> | Validates, sends the template to the provider for review, and saves it locally | `POST templates`, `templates.create` |

### Step by step
**Task: Create a Marketing template with a variable**
1. Pick the category Marketing. Type a name such as order_ready_update. Pick the language. Click Next.
2. Pick the header type (or None). If Image, upload a JPG or PNG sample.
3. Type the body. Click Add variable to insert {{1}}. Type a sample value for it in the sample box.
4. Optionally add a footer and buttons (for example Visit Website with an URL).
5. Check the preview. Click Submit to <provider>.
6. Read the message "Template ... submitted (STATUS). Sync again after Meta approves it."

**Task: Create an Authentication (OTP) template**
1. Pick Authentication. Set the expiry minutes and the button text. Keep the security line if needed.
2. Submit. WhatsApp writes the body text itself.

**Task: Create a carousel**
1. Pick Marketing, then Carousel. Add at least two cards. Upload one sample per card (all the same media type).
2. Set the card bodies and CTAs (all cards must match: all with a body or all without, all with a CTA or all without).
3. Submit.

### Rules and limits
- Name: required (except Authentication). Only lowercase letters, numbers and underscores. The page converts the name before submit.
- Language: a two-letter code, optionally with a country (for example en or en_US).
- Body: required (except Authentication). Max 1024 characters in the form. Each {{n}} needs a sample value, in order, separated by commas (the sample boxes do this).
- Variables must not be at the start or end of the body. The body needs at least 3 words per variable plus 1 (for example 1 variable needs 4 words, 2 variables need 7 words).
- Category: Marketing, Utility or Authentication only. The form tells you that offers, promotions and re-engagement must be Marketing. The server checks only that the category is one of the three values; it does not check the content.
- Carousel: Marketing only, 2 to 10 cards, all cards of the same media type. The top-level header, footer and CTA are not used for carousels.
- Header: Text needs text. Media headers (Image, Video, Document) need an upload or a sample URL.
- Header upload (`templates/header-media`): JPG and PNG for images (WEBP and GIF are refused), PDF, MP4 and 3GPP video, max 16 MB.
- Buttons: max 10 in total, max 2 Visit Website, max 1 Call Phone Number. Button text max 25. A URL must be valid. A URL with {{1}} needs a URL example. A phone number must be 7 to 15 digits, with an optional plus.
- Authentication: no carousel. Expiry 1 to 90 minutes. Button text max 25.
- Submit: the template is sent to the provider with category change allowed. The local record stores the provider's status (PENDING if none is returned), the body, header, footer, buttons and variables. Activity log entry: `create` (module `templates`).
- Double submit: the submit button is disabled while the request runs.

### If something goes wrong
- "Name and body are required." - fill both fields (not for Authentication).
- "Name must be lowercase letters, numbers, and underscores only." - change the name.
- "Language must be in `en` or `en_US` format." - pick a language from the list.
- "Please enter sample text for variable {{n}}." - fill the sample box.
- "The message body cannot start with a variable..." / "...end with a variable..." - add words.
- "This template has too many variables for its length..." - add words or remove variables.
- "Choose a template category..." - pick Marketing, Utility or Authentication.
- "Carousel templates need between 2 and 10 cards." / "All carousel cards must use the same media type." - fix the cards.
- "WhatsApp header images must be JPG or PNG..." - save the image as JPG or PNG.
- "File exceeds 16MB limit." / "Unsupported file type for template header: ..." - choose another file.
- "You can add at most 10 buttons." / "WhatsApp allows at most 2 Visit Website buttons." - remove buttons.
- Provider error on submit - shown as the message. Check the template content against the provider's rules and try again.

---

## Marketing > Template Library > Template Details
> **Pre-requisites**
> - Permission `templates.view` to open. `templates.delete` to delete. `chat.send`, `templates.sync` or `templates.create` plus APPROVED status to send a test.

**Where:** `/templates/{id}` | **Permission:** `templates.view` | **Controller:** `Templates::show`, `Templates::delete` (`POST templates/{id}/delete`), `Templates::preview` (`GET templates/{id}/preview`), `Templates::sendTest` (`POST templates/{id}/send-test`)

Shows one template: its details, a preview of the message, and the actions for it.

### What you see on the screen
- Back to Templates button.
- Send Test button (APPROVED templates only, and only for users who can send).
- Delete button (needs `templates.delete`), in a form with a confirmation. The confirmation says the template will be deleted from the provider as well.
- Details panel: template data (name, language, category, status, and the rest of the stored fields).
- Preview panel: header, body, footer and the buttons (shown as disabled buttons).
- Send Test dialog: recipient phone, a variable box per template variable, error box and Send Test.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Back to Templates | Returns to the list | `templates`, `templates.view` |
| Send Test | Opens the Send Test dialog | `templates/{id}/preview`, then `templates/{id}/send-test` |
| Send Test (submit) | Sends the test message | `POST templates/{id}/send-test` |
| Delete | Confirms, then deletes the template (see Rules) | `POST templates/{id}/delete`, `templates.delete` |

### Step by step
**Task: Delete a template**
1. Open the template and click Delete.
2. Confirm. The template is removed from the provider and from this app.

### Rules and limits
- Delete order: the app first asks the provider to delete the template. If the provider call fails, the app logs a warning and still deletes the local record. The provider may still have the template, so check the provider after a failed delete.
- Activity log entry: `delete` (module `templates`).
- Send Test rules are the same as on the list page.

### If something goes wrong
- "Template not found." - wrong ID or already deleted. You are sent back to the list.
- Template still shows in the provider after delete - the provider call failed. Delete it in the provider's dashboard.

---

## Marketing > Template Library > Email Templates (channel)
> **Pre-requisites**
> - Permission `templates.view` to open. `emails.send` to create, edit or duplicate. `emails.delete` to delete.

**Where:** `/templates?channel=email` | **Permission:** `templates.view` | **Controller:** `Templates::index` (dispatches to `Templates::emailTemplates`); save and delete go through `EmailManager::saveBuilder` and `EmailManager::deleteBuilder`

The email template library. It is the same data as the Templates & Builder tab in Email Manager.

### What you see on the screen
- Header button: Create Template (needs `emails.send`).
- Channel tabs (WhatsApp Templates and Email Templates).
- Four status tiles: All (total), Active, Draft and Archived. Each one filters the list.
- Filter bar: search box (name or subject), Status select (All Statuses, Active, Draft, Archived), Filter and Reset buttons.
- Table: Template Name, Default Subject Line, Status, Updated, Actions (Preview, Edit, Duplicate, Delete).
- Empty state with a Create Template button.
- Preview dialog: the template rendered in a sandboxed frame, with its subject.
- Editor dialog "Email Template Designer": Template Name (required, max 191), Status (Active, Draft, Archived), Subject (max 255, example with {{name}}), HTML content editor, attachment (max 5 MB, remove button), Preview, Cancel and Save.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Create Template / empty-state create | Opens the editor with an empty form | `emails.send` (button hidden without it) |
| Status tiles and filter | Filter the list | `templates?channel=email&status=...`, `templates.view` |
| Search / Filter / Reset | Searches name and subject | `templates?channel=email&q=...`, `templates.view` |
| Preview (eye) | Shows the saved content in a sandboxed preview | none (client) |
| Edit (pencil) | Opens the editor with the saved content | none (client), save posts to `email-manager/builders` (`emails.send`) |
| Duplicate | Opens the editor with a copy: same name, subject and HTML, status Draft, no attachment | none (client), save posts to `email-manager/builders` (`emails.send`) |
| Delete (trash) | Confirms "Are you sure you want to delete ...?" then deletes | `POST email-manager/builders/{id}/delete`, `emails.delete` |
| Preview (in editor) | Shows the unsaved content | none (client) |
| Save (in editor) | Saves the template | `POST email-manager/builders`, `emails.send` |

### Step by step
**Task: Duplicate a template**
1. Click Duplicate on a template.
2. Change the name and content if needed. The status is set to Draft.
3. Click Save.

### Rules and limits
- The list shows the newest 100 templates.
- Counts: All, Active, Draft and Archived come from the whole table.
- Save and delete rules are the same as Templates & Builder in Email Manager.
- Duplicate does not copy the attachment.
- After a save, the saved email is shown in the preview after the page reloads.

### If something goes wrong
- The Create button is missing - the user lacks `emails.send`.
- "Template deleted" message but the row stays - reload the page.
- Save error messages come from the server (see Templates & Builder).

## Automation > Workflows
> **Pre-requisites**
> - Permission `automations.view` to open the list. Create needs `automations.create`, edit and toggle need `automations.edit`, delete needs `automations.delete`.
> - Sync needs `automations.create` or `automations.edit` to show the button, and `automations.create` on the server.
> - Approved WhatsApp templates, if a workflow sends templates.
> - Cron `automations:process` every minute (per project notes) for delayed steps, birthdays and wait-for-reply timeouts.

**Where:** `/automations` | **Permission:** `automations.view` | **Controller:** `Automations::index` (table data: `Automations::data`)

The Workflows list shows every WhatsApp workflow of this client. Each workflow has a trigger, a priority and an on/off switch. The visual steps are edited in the builder.

### What you see on the screen
- Tabs at the top: **WhatsApp Workflows** (this page), **Email Workflows (Auto Drips)** (`/automations?channel=email`), and **Sequences** (only if `sequences.view`).
- A **Workflows** card with a table. Columns: Name, Trigger, Priority, Active, Updated, Actions.
- Under the name: "Visual workflow" if the workflow has a saved canvas, or "Synced from External" for imported workflows.
- Trigger shows the raw trigger code, for example `incoming_message` or `keyword_matched`.
- Priority: lower number runs first. Default priority for a new workflow is 10.
- Active: an On or Off button. Without `automations.edit` it is plain text.
- Search box (DataTables). Default sort is by priority, ascending.
- Empty state: "No automations yet. Create a workflow to get started."

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| New workflow | Opens the create form | `GET /automations/create`, `automations.create` |
| Sync workflows (label depends on active WhatsApp provider) | Imports workflows from the active provider as Off, then reloads. Shows "created / updated / skipped" counts. | `POST /automations/sync-cheerio`, `automations.create` |
| On / Off (per row) | Flips `is_active` between 1 and 0 | `POST /automations/{id}/toggle`, `automations.edit` |
| Edit (pencil) | Opens the workflow form | `GET /automations/{id}/edit`, `automations.edit` |
| Builder (diagram icon) | Opens the visual builder | `GET /automations/{id}/builder`, `automations.edit` |
| Duplicate (copy icon) | Copies the workflow and its steps. The copy stays Off and opens in the builder. | `POST /automations/{id}/duplicate`, `automations.create` |
| Delete (trash icon, confirm) | Deletes the workflow and its saved steps | `POST /automations/{id}/delete`, `automations.delete` |

### Step by step
**Task: Turn a workflow on or off**
1. Open **Automation > Workflows**.
2. Click **On** or **Off** in the Active column.
3. The page reloads with "Automation enabled." or "Automation disabled."

**Task: Copy a workflow**
1. Click the copy icon on the row.
2. The copy opens in the builder. Its name is the same, and it stays Off until you turn it on.

**Task: Delete a workflow**
1. Click the trash icon.
2. Confirm the dialog.
3. The workflow and its steps are removed.

**Task: Sync workflows from the provider**
1. Click **Sync workflows** (or the provider label).
2. Wait for the message. Imported workflows are Off. Review them before you turn them on.

### Rules and limits
- Only active workflows (`is_active = 1`) run. Matching workflows run in priority order, lowest number first.
- Delete removes the saved steps first, then the workflow. There is no undo.
- Duplicate and sync create workflows as Off.
- Toggle and duplicate write activity log entries (`toggle`, `create`). Create, update and delete also write entries (`create`, `update`, `delete`, module `automations`).
- Sync: the success message says "Imported as Off - review before enabling." Whether sync writes its own activity log entry is not verified.

### If something goes wrong
- "Automation not found." (edit or builder redirect back to the list) means the workflow ID does not exist in this client.
- Toggle on a missing workflow returns HTTP 404 with "Not found."
- Sync failure shows the error text from the sync service, and the server log gets "Workflow sync failed".

---

## Automation > Workflows > New or edit workflow
> **Pre-requisites**
> - `automations.create` for the new form, `automations.edit` for the edit form.
> - Approved WhatsApp templates if the steps use templates.
> - Steps are built in the builder, not on this form.

**Where:** `/automations/create` (new), `/automations/{id}/edit` (edit) | **Permission:** `automations.create` / `automations.edit` | **Controller:** `Automations::create`, `Automations::store`, `Automations::edit`, `Automations::update`

This form sets the workflow name, trigger, priority, on/off state and an optional filter. Steps are not changed here. Use the builder for steps.

### What you see on the screen
- Header buttons: **Open builder** (edit only), **Back**.
- **Name** (required, max 191 characters).
- **Trigger** (required). A grouped dropdown:
  - WhatsApp: Incoming WhatsApp (`incoming_message`), Keyword matched (`keyword_matched`), Messenger, Instagram.
  - Contacts: New contact (`contact_created`), Tag added, Attribute updated, New form response (`form_response`), Birthday.
  - Campaigns: Campaign sent (`campaign_sent`), Campaign reply received (`campaign_replied`).
  - Schedule: Scheduled / cron (`schedule`).
  - Integrations: Shopify event, Facebook lead, Kylas event create, Kylas event update, Pabbly event, Incoming webhook, Commerce event.
  - An existing trigger that is not in the list shows under "Other".
- **Priority** (number, default 10).
- **Active** checkbox (on by default for a new workflow).
- **Filter query (JSON)** textarea. Empty means no filter. Example in the placeholder: `{"query":"content contains hello"}`.
- A note: name, trigger and priority save here. Steps stay on the canvas.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Open builder | Opens the canvas for this workflow | `GET /automations/{id}/builder`, `automations.edit` |
| Back / Cancel | Returns to the list without saving | `GET /automations` |
| Save (new) | Creates the workflow, then opens the builder | `POST /automations`, `automations.create` |
| Save (edit) | Updates name, trigger, priority, active, filter, then returns to the edit form | `POST /automations/{id}`, `automations.edit` |

### Step by step
**Task: Create a workflow**
1. Click **New workflow** on the list.
2. Enter a name and pick a trigger.
3. Set the priority and the Active box.
4. Optional: enter a filter query as a JSON object.
5. Click **Save**. The builder opens. Design the steps there.

**Task: Change the trigger or filter of a workflow**
1. Click **Edit** on the list.
2. Change the trigger, priority, active state, or filter.
3. Click **Save**. The page shows "Automation updated."

### Rules and limits
- Name is required, max 191. Trigger is required, max 100 characters. Priority must be an integer.
- Filter query must be a JSON object, not a list. Invalid JSON is rejected with: "Filter query must be a JSON object, for example {"query":"content contains hello"}." The text is kept in the form.
- Empty filter is saved as no filter.
- On update, the saved steps are not changed by this form. The form only updates the fields shown above.
- Create writes activity log `create` ("Automation created"). Update writes `update` with a list of changed fields (old and new values).

### If something goes wrong
- Validation errors appear on the form and the entered values are kept.
- "Automation not found." on edit or update: the workflow ID is missing.
- Filter JSON error: fix the JSON and save again.

---

## Automation > Workflows > Workflow builder
> **Pre-requisites**
> - `automations.edit` to open and save. Duplicate also needs `automations.create`.
> - Facebook Lead trigger: a Meta App ID and App Secret saved in Settings, and a Lead Login Config ID on the Meta app settings page. The page tells you to save the config ID and refresh.
> - AI reply and AI copilot buttons appear only when AI is enabled. The AI call tile appears only when the AI voice agent is active with consent confirmed.
> - Approved templates for template steps. Tags and agents for those nodes.
> - Cron `automations:process` every minute for delay and wait-for-reply steps. Cron `queue:process` every minute sends the queued messages.

**Where:** `/automations/{id}/builder` | **Permission:** `automations.edit` | **Controller:** `Automations::builderPage` (save: `Automations::builder`)

The builder is a drag-and-drop canvas. You place a trigger, then actions and conditions, then connect them. On save the canvas is turned into the workflow steps the engine runs.

### What you see on the screen
- **Top bar:** Back arrow, workflow name (editable), trigger pill, **Active** switch, zoom out, zoom level, zoom in, fit to view, **AI Copilot** (only if AI is enabled), **Duplicate** (only with `automations.create`), **Save**.
- **Left palette** (drag onto the canvas):
  - Triggers (18 tiles), Actions (up to 20 tiles), Conditions (9 tiles), and an **End** tile.
  - A hint: drag blocks onto the canvas, connect a green port to a grey port, pan with Space plus drag or middle mouse.
- **Canvas:** nodes with ports. Edges are drawn as curves. True and false edges have their own colours.
- **Right inspector:** settings for the selected node, plus a **Delete node** button. The button is hidden for the only trigger.

### Trigger tiles on the palette
Incoming WhatsApp, Campaign Sent, Shopify Events, Facebook Lead, Kylas Event Create, Kylas Event Update, Pabbly Event, Incoming Webhook, Messenger, Instagram, Commerce Event, New contact, New form response, Keyword matched, Tag added, Attribute updated, Birthday, Campaign reply.
The trigger dropdown in the inspector also has **Schedule** and the imported **External workflow** type.

### Trigger fields (inspector)
| Trigger | Fields shown |
|---|---|
| Incoming WhatsApp, Keyword matched, Messenger, Instagram | Optional keyword / filter (text, comma-separated). Match type: Contains, Exact, Starts with. A blank keyword matches any inbound message on the channel. Case and punctuation are ignored. |
| Campaign Sent, Campaign reply | Campaign ID (optional, blank = any) |
| Shopify Events | Shopify topic: Any topic, orders/create, orders/updated, orders/paid, orders/cancelled, customers/create, customers/update, checkouts/create, fulfillments/create. Or a custom topic. |
| Facebook Lead | Facebook login wizard (see the next section) |
| Kylas Event Create / Update | Object type: Any object, lead, deal, contact, company, activity. Event type filter (optional). |
| Pabbly Event | Event type, Source filter |
| Incoming Webhook | Webhook token, Optional secret. Hint shows the URL: POST to the webhook base with `/{token}` at the end. |
| Messenger, Instagram | Page / IG account ID |
| Commerce Event | Event type: Any event, order_created, order_updated, payment_received, cart_abandoned, product_inquiry |
| New form response | Form ID (blank = any form) |
| New contact | Hint only: fires on a new WhatsApp inbound or manual contact |
| Tag added | Tag (dropdown of saved tags). Optional. |
| Attribute updated | Attribute (or Any attribute), New value (optional, blank = any change). Hint: use {{attribute}}, {{attribute_value}}, {{old_value}}. |
| Birthday, Schedule | Hint only: processed by the daily automations cron |

### Condition tiles and fields
| Condition | Fields shown |
|---|---|
| If / Else (`message_contains`) | Value (text). Matches message text. |
| A/B split | Percent sent to path A (1-99, default 50). Path B gets the rest. Each contact always gets the same path at this node. |
| Message equals | Value (text) |
| Caption contains | Caption contains (text). Matches text or a media caption. |
| Message type | Message type: text, image, video, document, audio, button, interactive |
| Has tag | Tag dropdown |
| Within 24h window | Value (text). Result is true when the contact is inside the 24-hour customer window. |
| Contact status | Value (text), default `active` |
| Attribute condition | Attribute, Operator (Equals, Not equals, Contains, Does not contain, Is empty, Is not empty), Value (dropdown if the attribute has options, date picker for date attributes, otherwise text) |

Each condition has two output ports: true and false.

### Action tiles and fields
| Action | Fields shown and what it does |
|---|---|
| System initiated | Approved WA template, fallback note. Sent only to contacts with recorded WhatsApp opt-in, outside the 24-hour window. |
| Response message / Send text | Body text (variables allowed), image URL (optional, shows a preview), "Configure input options" list (add up to 10 options, each max 24 characters), "Save reply in a variable". With options, the step asks a question (see Ask question). |
| Ask question | Question text, Answer type: Free text, Buttons (max 3), List (max 10). Free text: Validate answer (Any text, Number, Email, Phone number). Buttons/List: Options (one per line), List button text (list only, max 20). Save answer to attribute. Wrong answer message. Wait for reply (minutes, 1 to 10080, default 1440). |
| Send media | Media type (image, video, document), Media URL (https, public), Caption (optional), File name (document only) |
| Collect Images | How many images (1-20), Prompt message. Stores received images on the contact until the count is met. Pauses the flow until then. |
| Send WA template | Template (approved), language, template variables (one box per placeholder, with contact and attribute chips) |
| Send email | To (optional, blank = contact email), Subject, Body. Uses the active email provider. |
| Update attribute | Attribute (mobile is not allowed here), New value (text, with variables). Core fields (name, email and so on) update the contact; other keys go to custom attributes. |
| Update attributes (bulk) | Rows of attribute and value. Add row or remove row. |
| AI reply (AI enabled only) | Extra instruction (optional, max 500). The AI writes a reply to the last customer message, in the customer language. |
| AI call (voice agent active only) | Call label (max 40), WhatsApp heads-up (optional, max 300) |
| Add tag / Remove tag | Tag (dropdown) or Tag name (typed). A missing tag name is created on add. |
| Assign agent | Agent dropdown of active users. Sets the contact and conversation owner. |
| Assign to bot | Hint only: marks the conversation as Chatbot and clears the human assignee |
| Update chat status | Chat status: open, pending, resolved, chatbot, intervened |
| Add note | Note (text, variables allowed). Saved as an internal note. |
| Delay | Delay (minutes, minimum 1, palette default 5). Stops this run and resumes after the delay. |
| Webhook | URL, Method (POST, GET, PUT, PATCH), headers, mapped values from contact attributes, Branches checkbox. Hint: use {{contact.name}} in the URL or headers. |
| End | No fields. Stops the workflow at this node. |

### Buttons and actions on the builder page
| Control | What it does | Route / permission |
|---|---|---|
| Back arrow | Returns to the list | `GET /automations` |
| Active switch | Sets the workflow on or off when you save | Saved with **Save** |
| Zoom out / zoom in / fit | Changes the view only | none |
| AI Copilot | Opens the AI copilot panel to edit or design the workflow | only if AI is enabled |
| Duplicate | Copies the workflow | `POST /automations/{id}/duplicate`, `automations.create` |
| Save | Saves graph, name, active state, trigger type and filter | `POST /automations/{id}/builder` (AJAX), `automations.edit` |
| Drag a tile to the canvas | Adds a node. Dropping a new trigger replaces the existing trigger. | client side |
| Delete node / Delete key | Removes the selected node and its edges | client side |
| Click an edge, then Delete | Removes that edge | client side |
| Inspector: Add option / x (remove option) | Adds or removes an answer option | client side |
| Inspector: Add row / Remove (bulk attributes) | Adds or removes an attribute row | client side |
| Inspector: + Variable | Inserts a variable: Contact (Name, Mobile, Email), Attributes (each attribute), Flow (Last answer) | client side |
| Space + drag, middle mouse drag | Pans the canvas | client side |
| Ctrl + scroll, Ctrl + plus / minus | Zooms | client side |

### Step by step
**Task: Build a simple reply workflow**
1. Open the workflow and click **Builder**.
2. Drag **Incoming WhatsApp** onto the canvas. Set the keyword and match type.
3. Drag **Response message** and set the body text.
4. Connect the trigger's green port to the grey port of the message.
5. Drag **End** and connect the message to it.
6. Click **Save**. The toast says "Workflow saved."

**Task: Ask a question with buttons**
1. Drag **Ask question**. Enter the question text.
2. Set Answer type to Buttons (max 3).
3. Enter the options, one per line. Each option gets its own output port.
4. Connect each option port to its next step. A "No reply" path is used when the wait times out.
5. Optional: set Save answer to attribute.
6. Click **Save**.

**Task: Add a condition**
1. Drag a condition tile, for example **If / Else** or **Has tag**.
2. Set its fields. Connect the true and false ports to different next steps.
3. Click **Save**.

### Rules and limits
- The graph must have exactly one trigger.
- Flows move forward only. A loop is rejected.
- Every edge must point to an existing node. Ports are `out`, `true`, `false`, or `opt_N` for question options.
- The save runs a check. Problems block the save and are listed in the message. Examples of checked items: question text, options count (buttons max 3), option length (20 for buttons, 24 for lists), empty reply text, send media type (image, video, document) and a public https URL, template name, attribute name pattern, tag name, reply options.
- On save, the canvas is turned into the workflow steps. Old steps are replaced. The trigger type is stored on the workflow. An imported External trigger is saved as `incoming_message`.
- Saving the canvas keeps the saved name if the name box is empty, and keeps the saved filter from the edit form.
- Free text and buttons are sent only inside the 24-hour window. Contacts who sent STOP get no automated replies.
- Templates: outside the window, only approved templates are sent, and only to contacts with recorded opt-in.
- Ask question: one open question per contact. A wrong answer is asked again once (retry count default 1). No reply in time follows the No reply path.
- Collect Images pauses the flow until the count is reached.
- Delay stops this run and resumes it later from the queue. Without a delay value the engine uses 60 seconds.
- Webhook: the URL must be public. Local names are refused unless the environment is development. Timeout is 1 to 30 seconds (default 15).
- AI reply is skipped (the flow moves on) when AI is not configured, the contact opted out, is outside 24 hours, a human has taken over, the cooldown or consecutive cap applies.
- Catch-all rule: a workflow with only an incoming message trigger, no keyword, no filter and no condition answers each contact once per cooldown window (setting in the WhatsApp config).
- Activity log: `builder_save` ("Workflow canvas saved") with the rule count.

### If something goes wrong
- Red toast with the problem text (for example a node with empty text, a question with no options, or a missing trigger). Fix the node named and save again.
- "Automation not found." (404) on save: the workflow was deleted in another tab.
- "flow_graph or rules required." (422): the save sent no canvas data. Reload the builder.
- If the Facebook login or lead form list shows nothing, see the next section.
- If a step does not run, check the workflow is Active, the trigger matches, and `automations:process` and `queue:process` run every minute.

---

## Automation > Workflows > Test run
> **Pre-requisites**
> - `automations.edit` for the builder features below.
> - An active workflow, and a contact with a valid mobile number for live tests.

**Where:** no dedicated test-run screen | **Permission:** none on its own | **Controllers:** none on screen (API: `AutomationsController::validateGraph`, `AutomationsController::trigger`)

There is no "Test run" button in the Workflows screens. The code has these closest features.

### What you see on the screen
- No test-run panel exists in the builder or the list.
- **Send Test Lead Now** in the Facebook Lead trigger inspector. It creates a real test lead on Meta, which then runs the workflow. See the Facebook Lead Ads wizard section.
- **Open Meta Lead Testing Tool** (Meta page, external).

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Send Test Lead Now | Sends a test lead for the chosen form. The Facebook Lead workflow runs. | `POST /automations/facebook/test-lead`, `automations.edit` |
| Validate graph (API only, not on screen) | Checks a workflow graph without saving. Returns errors, warnings and the steps the app would store. | `POST /api/v1/automations/validate` (API key) |
| Trigger workflow (API only, not on screen) | Runs a trigger for a contact through the API | `POST /api/v1/automations/trigger` (API key) |

### Rules and limits
- Validation (API) checks: exactly one trigger, known action types, edges that point to real nodes, no loops, and the fields each action needs (text, media URL, template name, attribute name, tag name, question options).
- The builder save uses the same kind of checks and blocks the save when one fails.
- Command-line diagnostic commands exist in `app/Commands` (for example `WorkflowTest.php`). They are for developers and are not on any screen.
- Not verified: whether a live trigger from a real message is logged in a separate test history. No such history screen was found.

### If something goes wrong
- A workflow that does not run in a live test: check it is Active, the trigger matches the message or event, the filter does not exclude it, and the cron `automations:process` and `queue:process` run every minute.
- The validate API returns `ok: false` with a list of errors. Fix each one and check again.

---

## Automation > Workflows > Facebook Lead Ads login wizard
> **Pre-requisites**
> - `automations.edit`.
> - Meta App ID and App Secret saved in Settings. The platform app is used unless the client runs its own app with its own configuration.
> - A Lead Login Config ID on the Meta app settings. Without it the login uses classic permissions.
> - A Facebook profile with access to the portfolio, ad account and Page that hold the Lead Ads forms.
> - A Lead form on the Page, if you want to send a test lead.

**Where:** inside `/automations/{id}/builder`, Facebook Lead trigger inspector | **Permission:** `automations.edit` | **Controllers:** `Automations::facebookLogin`, `facebookAccounts`, `facebookPages`, `facebookConnect`, `facebookTestLead`

This wizard connects a Facebook Page's Lead Ads to a workflow. Each step loads the next dropdown. Connecting the Page stores its token and subscribes the lead webhook.

### What you see on the screen
- **Login with Facebook** button and a status line. The status line shows "Connected page: ..." once a Page is set.
- Hints: add the Meta App ID and App Secret in Settings first, or save the Lead Login Config ID and refresh.
- Dropdowns in order: **1. Portfolio**, **2. Ad account**, **3. Lead page**, **Lead form** (blank = any form on the Page).
- A **Test & Preview Lead Form** card with:
  - **Send Test Lead Now (1-Click)** (disabled until a form is chosen).
  - "Open Meta Lead Testing Tool" link (opens in a new tab).
  - "View Instant Forms in Meta Suite" link (appears after a Page is chosen).
  - A summary of the Page and form.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Login with Facebook | Opens Facebook login. Sends the token or code to the server. The server lists portfolios and profile Pages. | `POST /automations/facebook/login`, `automations.edit` |
| 1. Portfolio (change) | Loads ad accounts for the portfolio. Profile Pages appear as "Pages on this Facebook profile". | `POST /automations/facebook/accounts`, `automations.edit` |
| 2. Ad account (change) | Loads lead Pages for this ad account | `POST /automations/facebook/pages`, `automations.edit` |
| 3. Lead page (change) | Saves the Page and its token to Settings, subscribes the lead webhook, and loads the forms | `POST /automations/facebook/connect`, `automations.edit` |
| Lead form (change) | Sets the form. Enables the test button. | client side |
| Send Test Lead Now | Creates a test lead on Meta for the chosen form. The workflow then runs. | `POST /automations/facebook/test-lead`, `automations.edit` |
| Open Meta Lead Testing Tool | External Meta testing page | external link |
| View Instant Forms in Meta Suite | External Meta forms page for the Page | external link |

### Step by step
**Task: Connect a Lead Ads Page to a workflow**
1. Open the workflow builder. Drag **Facebook Lead** and select it in the inspector.
2. Click **Login with Facebook**. Allow the requested permissions.
3. Choose **1. Portfolio**. Wait for the ad account list.
4. Choose **2. Ad account**. Wait for the Page list.
5. Choose **3. Lead page**. The Page is connected and the forms load.
6. Optional: choose a **Lead form**. Leave it blank for any form on the Page.
7. Click **Save** on the builder.

**Task: Send a test lead**
1. Choose a Lead form.
2. Click **Send Test Lead Now**. The toast says "Test lead submitted to Meta successfully! Webhook will trigger your automation."
3. Check the workflow ran (activity log and the conversation).

### Rules and limits
- The classic login asks for: pages_show_list, pages_read_engagement, pages_manage_metadata, pages_manage_ads, leads_retrieval, business_management, ads_read. Missing permissions are reported.
- Connecting a Page saves the Page ID and its Page access token in client Settings. The portfolio ID is saved with it, except when the choice is "Pages on this Facebook profile" (no portfolio is saved then).
- If the lead webhook cannot be subscribed, the Page is still saved and a warning is shown.
- Meta allows one active test lead per form. The previous test lead is deleted before a new one is sent.
- Test lead uses the saved Page token, or the token from the login session.
- Connecting a Page writes activity log `update` ("Connected Facebook lead page ..."). Sending a test lead also writes an entry.
- Choosing a different Page or form clears the old form list and summary.

### If something goes wrong
- "Add the Meta App ID and App Secret in Settings first." or "Set the Meta App ID and App Secret in Settings before connecting Facebook." The app credentials are missing.
- "Facebook login is still loading. Click again in a second." The Facebook SDK has not loaded yet.
- "Facebook login was cancelled." The login window was closed or denied.
- "Facebook login could not be loaded." The SDK script failed to load (blocked or offline).
- "Facebook login code is not valid. Login again." or "Facebook login token is not valid. Login again."
- "Login with Facebook again, then pick the portfolio." The login session expired.
- "Facebook did not give a Page token. Login again and allow access to this Page." Allow access to the Page in the login dialog.
- "Facebook authorization required for this page (...). Please click Login with Facebook above first, or use the Meta Lead Testing Tool..." Test lead needs a login first.
- "Please select a Lead Form first." Choose a form before the test.
- "No Page on this account", "No portfolio on this profile", "No lead Page found." Nothing is linked to that choice on Meta.
- "Facebook could not be reached. Try again." Network problem.

---

## Automation > Email Workflows (Auto Drips)
> **Pre-requisites**
> - `automations.view` to see the tab.
> - `emails.send` to create, edit or duplicate a drip. `emails.delete` to delete one.
> - Email builder templates are optional. A step can use custom HTML instead.
> - Note: the code does not show an automatic sender for drips. See the rules below.

**Where:** `/automations?channel=email` | **Permission:** `automations.view` | **Controllers:** `Automations::index` (channel=email), `Automations::dripsData`, `EmailManager::saveDrip`, `EmailManager::duplicateDrip`, `EmailManager::deleteDrip`

This tab lists the email drip sequences of this client. A drip is a set of email steps with a delay after the previous step.

### What you see on the screen
- Tabs: WhatsApp Workflows, **Email Workflows (Auto Drips)** (active), Sequences.
- Summary cards: total workflows, active workflows, total steps.
- **Create** button (header, shown with `emails.send`).
- A table: Name (with description), Trigger, Steps (count), Status (badge), Actions.
- Trigger badges: "On Tag: <tag>", "On New Contact", or "Manual / API Trigger".
- Status badges: Active, Draft, Paused (and Archived, if stored).
- Empty state has a create button.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Create (header) / Create first drip | Opens the drip modal with one default step | client side, then `POST /email-manager/drips` |
| Edit (pencil) | Opens the modal with the drip and its steps | `POST /email-manager/drips` (save), `emails.send` |
| Duplicate (copy icon) | Copies the drip and its steps as a draft | `POST /email-manager/drips/{id}/duplicate`, `emails.send` |
| Delete (trash icon, confirm) | Deletes the drip and its steps | `POST /email-manager/drips/{id}/delete`, `emails.delete` |
| Trigger Event (in modal) | When Contact is Tagged (`on_tag`), When New Contact is Added (`on_subscribe`), Manual Trigger Only (`manual`) | field of the save |
| Add step (in modal) | Adds a step card | client side |
| Remove step (x on the card) | Removes that step from the form | client side |
| Save (in modal) | Saves the whole drip. Steps are replaced. | `POST /email-manager/drips`, `emails.send` |

### Drip modal fields
- **Workflow Name** (required, max 191).
- **Status**: Active, Draft, Paused.
- **Trigger Event** (see above). **Tag Name** appears only for "When Contact is Tagged". It is free text.
- **Description** (optional).
- **Steps**, each with:
  - **Delay (hours after previous)**
  - **Email Subject** (required)
  - **Template**: "-- Custom HTML Content --" or one of your email builder templates
  - **Email content** (rich editor)

### Step by step
**Task: Create an email drip**
1. Open the **Email Workflows (Auto Drips)** tab. Click **Create**.
2. Enter a name. Choose a status and trigger.
3. For "On Tag", enter the tag name.
4. Fill the first step: delay, subject, template or content. Add more steps with **Add step**.
5. Click **Save**. The page reloads.

**Task: Duplicate a drip**
1. Click the copy icon. The copy is saved as a draft. The page reloads.

### Rules and limits
- Name is required. At least one step with a subject is required. Steps without a subject are dropped.
- Trigger values stored: `manual`, `on_subscribe`, `on_tag`. Any other value is saved as `manual`.
- Status values stored: draft, active, paused, archived.
- Saving replaces all steps in one database transaction. Step order follows the card order. Delay is 0 or more hours.
- Activity log: `email_drip_save` (save), `create` (duplicate), `email_drip_delete` (delete). Module `emails`.
- Not verified: no worker that reads `email_drips` and enrols contacts or sends steps was found in the code. The only send path found is "send step" on the Email Manager drips tab (`POST /email-manager/drips/send-step`, `emails.send`), which is outside this page.
- The delete confirmation says queued drip emails will stop. The code path for this was not verified.

### If something goes wrong
- "Drip name is required." (422) with the field error.
- "Please add at least one sequence step with a subject line." Add a subject to a step.
- "Failed to save drip." (500): the transaction failed. Nothing was saved. Try again.
- "Drip not found." (404): the drip was deleted in another tab.
- "Workflow duplicated as a draft." is the success message for duplicate.

---

## Automation > Sequences
> **Pre-requisites**
> - `sequences.view` to open the list. `sequences.create` to create, `sequences.edit` to edit and enroll contacts, `sequences.delete` to delete.
> - Contacts that exist in this client (enrollment uses the contact ID).
> - Cron `automations:process` every minute (per project notes). It sends due steps. The help text on the edit page says so.
> - Cron `queue:process` every minute, because each step is sent through the message queue.
> - Template steps need an approved WhatsApp template with the exact name.

**Where:** `/sequences` (list), `/sequences/create`, `/sequences/{id}/edit` | **Permission:** `sequences.view` (list), `sequences.create` (create), `sequences.edit` (edit and enroll), `sequences.delete` (delete) | **Controllers:** `Sequences::index`, `Sequences::data`, `Sequences::create`, `Sequences::store`, `Sequences::edit`, `Sequences::update`, `Sequences::enroll`, `Sequences::delete`

A sequence is a timed list of WhatsApp messages sent to one contact after another. Each step has a delay. A contact is enrolled, and the steps are sent by the worker as they become due.

### What you see on the list
- Tab bar (same as Workflows): WhatsApp Workflows, Email Workflows, **Sequences** (active).
- **Sequences** card with a table. Columns: Name, Steps (count), Active enrollments (count of enrollments with status `active`), Status (On/Off), Actions.
- Search box (DataTables, by name).
- Empty state: "No sequences yet. Create a multi-step drip (text or template) and enroll contacts."

### What you see on the form (create and edit)
- **Name** (text).
- **Active** checkbox (On by default for a new sequence).
- **Exit on reply** checkbox: "Stop when contact replies" (On by default for a new sequence).
- **Steps** list. Each step card has:
  - **Delay (min)** (number, 0 or more. Default for a new step is 60.)
  - **Type**: Text or Template
  - **Template name** (used when the type is Template, placeholder `hello_world`)
  - **Body text** (used when the type is Text, placeholder `Hi {{contact.name}}`)
- **Enroll contact** card (edit only): **Contact ID** (number, required, min 1) and **Enroll** button.
- A note on the edit page: "Worker: `php spark automations:process` advances due steps."

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| New sequence (list header) | Opens the create form | `GET /sequences/create`, `sequences.create` |
| Edit (pencil) | Opens the edit form | `GET /sequences/{id}/edit`, `sequences.edit` |
| Delete (trash, confirm) | Deletes the sequence, its steps and all its enrollments | `POST /sequences/{id}/delete`, `sequences.delete` |
| Save sequence (form) | Creates or updates the sequence and its steps | `POST /sequences` (create) or `POST /sequences/{id}` (update), `sequences.create` / `sequences.edit` |
| Add step (form) | Adds an empty step card (delay 60) | client side |
| Enroll (edit form) | Enrols the contact ID in this sequence | `POST /sequences/{id}/enroll`, `sequences.edit` |
| Cancel / Back | Returns to the list | `GET /sequences` |

Note: the step cards have no remove button. To remove a step, clear its body text (text steps) or its template name (template steps). Empty steps are skipped on save.

### Step by step
**Task: Create a sequence**
1. Open **Automation > Sequences**. Click **New sequence**.
2. Enter a name. Keep Active on. Keep **Exit on reply** on if the contact should stop when they answer.
3. Set the first step: delay (0 means it is due at once), type, and body or template name.
4. Click **Add step** for each more step. Set a delay for each one.
5. Click **Save sequence**. The page opens the edit view with "Sequence created."

**Task: Enroll a contact**
1. Open the sequence edit page. Find the contact ID in the contacts list.
2. Enter the Contact ID in **Enroll contact** and click **Enroll**.
3. The page reloads with "Contact enrolled." The first step is due after its delay.

**Task: Change a sequence**
1. Click **Edit**. Change the name, Active, Exit on reply, or steps.
2. Click **Save sequence**. The page shows "Sequence saved."

### Rules and limits
- Name is required on create ("Name is required."). On update, a blank name keeps the old name.
- At least one valid step is required on create ("Add at least one step."). On update, if the posted steps are all empty, the saved steps are kept.
- A text step needs body text. A template step needs a template name. Other steps are dropped.
- Enrolling needs an active sequence with at least one step. Enrolling the same contact again restarts the sequence at step 1 and makes it active again.
- Timing: the first step is due after its own delay from enrolment. Each later step is due after its own delay from the previous step's send.
- Each due step goes into the message queue with priority 4. Text steps fill `{{name}}`, `{{contact.city}}` and other attributes from the contact.
- Template steps are sent with the template name and language `en` and no variable values (verified in code).
- A sequence completes after its last step is sent. Enrollment status values: `active`, `completed`, `exited`.
- Exit on reply: when the contact sends a message, active enrollments in sequences with Exit on reply on are set to `exited`. This runs from the incoming message webhook.
- The worker checks up to 100 due enrollments per run.
- Deleting a sequence deletes its enrollments and steps.
- Activity log (module `sequences`): `create`, `update` (with steps replaced), `enroll`, `delete`.
- Not verified: a screen to stop one enrollment by hand. None was found.

### If something goes wrong
- "Sequence not found or inactive." Enrolment failed because the sequence is off or deleted.
- "Sequence has no steps." Add a step, then enrol.
- "contact_id required." The Contact ID box is empty.
- "Not found." on edit, update or delete: the sequence ID does not exist.
- A step never sends: check the sequence is active, `automations:process` and `queue:process` run every minute, and the queue item is not failed (see the Queue section).

---

## Automation > Keywords
> **Pre-requisites**
> - `keywords.view` to open the list. `keywords.create` to add, `keywords.edit` to edit and reorder, `keywords.delete` to delete.
> - Approved WhatsApp templates for Template replies (the form links to Sync templates when there are none).
> - An active workflow for "Start workflow" replies.
> - Contact attributes that exist, for the "Set attributes" part of the form. Manage them under Attributes.
> - No cron is needed. Keywords are matched when an inbound message arrives.

**Where:** `/keywords` (list), `/keywords/create`, `/keywords/{id}/edit` | **Permission:** `keywords.view` (list), `keywords.create`, `keywords.edit`, `keywords.delete` | **Controllers:** `Keywords::index`, `Keywords::data`, `Keywords::create`, `Keywords::store`, `Keywords::edit`, `Keywords::update`, `Keywords::delete`, `Keywords::reorder`

A keyword is an auto-reply rule. When an inbound WhatsApp message matches a keyword, the app sends the keyword's reply and runs its extra actions (groups and attributes).

### What you see on the list
- **Add keyword** button (header). The page shows it to everyone, but the server only allows it with `keywords.create`.
- A table: Order, Keyword, Match, Response Type, Active (On/Off badge), Actions.
- Actions: Edit (pencil) and Delete (trash, confirm). Edit and Delete show only with `keywords.edit` and `keywords.delete`.
- Search box (DataTables). Default order is by Order (menu order), ascending.

### What you see on the form
- **Keyword** (required, max 191). Several keywords can be typed separated by commas or new lines.
- **Match type**: Exact (default), Contains, Starts with.
- **Menu order** (number). New keyword: next number after the highest. Edit: the saved value.
- **Response type** (dropdown): Text, Template, Image + caption, Video + caption, Document + caption, Interactive list, Reply buttons, Menu (from children), Start workflow, No reply (actions only).
- **Parent keyword** (optional): None, or a top-level keyword. Use it to make this keyword a choice inside a menu.
- **Active** checkbox.
- **Select template** (Template type): approved templates only.
- **Response content** (text). Message body, media URL, template name, or workflow ID, depending on the type.
- **Media URL** and **Caption** (Image, Video, Document types).
- **Workflow (automation)** dropdown of active workflows, and **Optional ack text** (Start workflow type).
- **Response payload (JSON)** with a **Regenerate** button. Usually filled for you. Needed for buttons, lists and menus.
- **Add to groups**: comma-separated group names. Each group is added to the contact.
- **Set attributes**: rows of attribute name and value, with a "Manage attributes" link.
- **Save** and **Cancel**.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Add keyword | Opens the create form | `GET /keywords/create`, `keywords.create` |
| Edit (pencil) | Opens the edit form | `GET /keywords/{id}/edit`, `keywords.edit` |
| Delete (trash, confirm) | Deletes the keyword | `POST /keywords/{id}/delete`, `keywords.delete` |
| Save (form) | Creates or updates the keyword | `POST /keywords` or `POST /keywords/{id}`, `keywords.create` / `keywords.edit` |
| Regenerate (payload) | Rebuilds the JSON payload from the content and type | client side |
| Cancel / Back | Returns to the list | `GET /keywords` |
| Reorder | Saves a new menu order for many keywords at once | `POST /keywords/reorder`, `keywords.edit`. **Not verified: no screen in this app calls this endpoint.** |

### Step by step
**Task: Add a keyword reply**
1. Open **Automation > Keywords**. Click **Add keyword**.
2. Enter the keyword, for example `hi, hello, namaste`.
3. Choose the match type. Use Exact for a single word, Contains for a word anywhere in the message.
4. Choose the response type, then fill the content (for text, the reply text).
5. Optional: add groups and attributes under "Set attributes" and "Add to groups".
6. Keep Active on. Click **Save**.

**Task: Make a menu**
1. Create the top keyword (for example `menu`) with response type Menu (from children).
2. Create each option keyword, set its Parent keyword to `menu`, and give it a response.
3. Customers who send `menu` get the choices. Each choice runs its own keyword reply.

**Task: Turn a keyword off**
1. Edit the keyword. Untick Active. Save. The keyword stays in the list as Off.

### Rules and limits
- Matching order: exact matches first, then starts-with, then contains. Within the same match type, the lower menu order wins, then the older keyword (lower ID).
- Only top-level keywords (no parent) are matched for a normal message. Menu options are reached through the menu.
- Matching ignores case, extra spaces and surrounding punctuation. "Hi!" equals "hi". Starts-with means the message begins with the keyword as a whole word. Contains means the keyword appears as a whole word or phrase.
- Replies are sent at once, not through the message queue. The reply is recorded as an outbound message.
- Contacts who opted out or are blocked get no reply. The keyword still counts as matched.
- Template replies need template consent. Other replies follow the same WhatsApp consent check.
- Response type "No reply (actions only)" runs the "Also do" actions and sends nothing.
- "Also do" actions run before the reply: groups are added (name up to 100 characters each), attributes are set. `{{message}}` in an attribute value is replaced by the customer's text. Contact placeholders also work.
- Attribute names must match the attribute name pattern. The core `mobile` field cannot be set here. An invalid value is refused on save, unless it has a `{{` placeholder.
- A "Start workflow" reply runs the workflow with the given ID. The ID comes from the payload or from numeric content.
- Activity log (module `keywords`): `create`, `update` (with changed fields), `delete`, and `update` for reorder.

### If something goes wrong
- "Keyword created." / "Keyword updated." / "Keyword deleted." are the success messages.
- Form errors are shown on the form and the typed values are kept. Examples: keyword required; match type must be exact, contains or starts with.
- Group error: a group name longer than 100 characters is refused.
- Attribute error: "Attribute ... is not a valid attribute name." or the attribute label plus the reason (for example an invalid date or number).
- "Keyword not found." (redirect) on edit or update: the keyword was deleted.
- A keyword does not reply: check it is Active, its match type fits the message, a higher-priority keyword is not matching first, and the contact is not opted out.

---

## Automation > Queue
> **Pre-requisites**
> - `queue.view` to open the page (the sidebar item needs it too). `queue.manage` for the process, retry and cancel buttons.
> - The WhatsApp provider configured in Settings. The queue reloads its credentials on each run.
> - Cron `queue:process` every minute and `queue:retry` every minute (per project notes).
> - Approved templates for template messages sent outside the 24-hour window.

**Where:** `/queue` | **Permission:** `queue.view` (page and data), `queue.manage` (actions) | **Controllers:** `Queue::index`, `Queue::data`, `Queue::stats`, `Queue::process`, `Queue::retryAll`, `Queue::retry`, `Queue::cancel`

The queue holds every outbound WhatsApp message (text, media, template) before it is sent. This page shows the jobs and lets you run, retry or cancel them.

### What you see on the screen
- Header buttons: **Process queue** (with `queue.manage`), **Retry Failed (n)** (only when there are failed items, with `queue.manage`), **Refresh**.
- Five KPI cards: Pending, Processing, Sent, Failed, Cancelled. Each card shows the count and filters the table when clicked. The counts refresh every 15 seconds.
- A **Queue jobs** card with a **status filter** dropdown (All statuses, Pending, Processing, Sent, Failed, Cancelled).
- Table columns: ID, Contact (link to the contact), Type, Status (badge), Attempts (used / max), Scheduled, Error, Actions.
- Failed items that used all attempts are marked as exhausted.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Process queue | Runs one batch of up to 50 due items now. Toast: "Processed N item(s): X sent, Y failed." | `POST /queue/process`, `queue.manage` |
| Retry Failed (n) (confirm) | Resets every failed item to pending with 0 attempts, then runs a batch of 50 | `POST /queue/retry-all`, `queue.manage` |
| Refresh | Reloads the counts and the table | `GET /queue/stats`, `GET /queue/data` |
| View (eye icon) | Opens a dialog with contact, type, error and the JSON payload | client side |
| Retry (redo icon, failed or cancelled items) | Resets the item to pending with 0 attempts, then runs a batch of 10. Shows "sent" or the error. | `POST /queue/{id}/retry`, `queue.manage` |
| Cancel (ban icon, pending or processing items, confirm) | Marks the item cancelled | `POST /queue/{id}/cancel`, `queue.manage` |
| KPI card | Sets the status filter to that status (click again to clear) | client side |
| Status filter | Filters the table by status | `GET /queue/data?status=...` |

### Statuses
- `pending`: waiting to be sent. Due when its scheduled time has passed.
- `processing`: claimed by a worker run.
- `sent`: delivered to the WhatsApp API.
- `failed`: stopped. Either the error is final, or attempts are used up.
- `cancelled`: stopped by a person.

### Step by step
**Task: Send the pending messages now**
1. Open **Automation > Queue**. Click **Process queue**.
2. Read the toast: how many were processed, sent and failed.

**Task: Retry one failed message**
1. Filter by **Failed**. Click the retry icon on the row.
2. The toast says the item was sent, or shows the new error.

**Task: Cancel a message that should not go out**
1. Filter by **Pending**. Click the cancel icon. Confirm.
2. The item shows Cancelled.

### Rules and limits
- Each batch claims items in priority order and sends them one by one. The page runs 50 items, the single retry runs 10, and the batch limit is at most 500.
- Free text and media can only be sent inside the 24-hour customer window. Outside it, only approved templates can be sent. Other messages fail with "Outside the 24-hour messaging window. Only template messages can be sent."
- Templates are checked against Meta approval right before sending. Marketing and campaign messages also need the right consent.
- Attempts: each run adds one attempt. The default maximum is 3.
- Temporary errors go back to pending with a delay. Rate-limit errors: 60 seconds, doubling each attempt, up to 30 minutes. Other temporary errors: 30 seconds, doubling, up to 30 minutes.
- A WhatsApp account rate limit stops the rest of the batch. Those items wait until the limit time.
- Campaign messages are postponed during the quiet send window.
- A per-second send limit can be set in the WhatsApp config.
- The cron `queue:retry` re-queues failed items, up to 20 per run, but only when the error is a retryable one. Policy blocks and opt-out errors are never resent by the cron.
- The manual **Retry Failed** button and the single **Retry** reset failed items without that check. Use them only when you know the cause is fixed.
- Cancel is allowed only for pending or processing items. Retry is allowed only for failed or cancelled items.
- Opening this page also runs due delayed automation jobs.
- Activity log (module `queue`): `process`, `retry_all`, `retry`, `cancel`.

### If something goes wrong
- "Queue item not found." (404) for a deleted item.
- "Only failed or cancelled items can be retried." / "Only pending or processing items can be cancelled." The item is in the wrong status.
- "Retry failed: <error>" shows the error from the last attempt. Fix the cause (for example the contact has no valid mobile, or the template was not approved), then retry.
- A message stays Pending: check `queue:process` runs every minute and that the scheduled time has passed. Check the WhatsApp provider settings.
- Many failed "Outside the 24-hour messaging window" items: send an approved template instead of free text.

---

## Social Scheduler > Calendar
> **Pre-requisites**
> - `social.view` to open the calendar. `social.create` to cancel, retry, publish now, reschedule, delete, or add a post.
> - At least one connected account (see Accounts). Only active accounts appear in the post form.
> - Cron `social:publish` every minute (per project notes), or the browser tick, which starts it when a post is due and the app is open. Without either, posts do not go out.

**Where:** `/social` | **Permission:** `social.view` | **Controllers:** `Social::index`, `Social::calendarData` (actions: `Social::cancel`, `retry`, `reschedule`, `delete`, `publishNow`, `schedule`, `textPost`)

The calendar shows every scheduled, publishing, published, failed and cancelled post by day. You can open each post and act on it.

### What you see on the screen
- A **Calendar** card with the month name, a previous arrow, a **Today** button, and a next arrow.
- A month grid. Each post is a coloured chip on its day. The colour and label follow the status.
- Status labels: Scheduled, Publishing (with percent), Published, Failed, Cancelled (for skipped).
- Clicking a chip opens the **Post** dialog. It shows Account, Type (post or reel), Status, Progress (while publishing), When, Error (if any), and a link **Open published post** (if the post is live).
- Reschedule field (date and time) for scheduled, failed or cancelled posts.
- Header buttons: **New text post** and **Schedule media posts** (opens the Media Library).
- The calendar checks for changes every 5 seconds, but it reloads about every 25 seconds. It reloads at every check while a post is publishing or due soon.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Today / previous / next | Moves the calendar month | client side (`GET /social/calendar-data?from=&to=`) |
| Chip (click) | Opens the post dialog | client side |
| Open published post | Opens the live post on the platform in a new tab | external link |
| Cancel post (scheduled or failed) | Marks the post Cancelled. It is not published. Confirm. | `POST /social/targets/{id}/cancel`, `social.create` |
| Retry now (failed) | Sets the post to scheduled now. It publishes within about a minute. | `POST /social/targets/{id}/retry`, `social.create` |
| Publish now (scheduled or failed) | Publishes this one post immediately | `POST /social/targets/{id}/publish-now`, `social.create` |
| Save new time (scheduled, failed or cancelled) | Sets a new future time | `POST /social/targets/{id}/reschedule`, `social.create` |
| Delete from calendar (any post except publishing) | Removes the post from the calendar. A published post stays live on the platform. Confirm. | `POST /social/targets/{id}/delete`, `social.create` |
| Delete from Facebook too / Delete from YouTube too (published Facebook or YouTube posts only) | Deletes the live post on the platform first. If that fails, nothing is removed. Confirm. | `POST /social/targets/{id}/delete` with remote=1, `social.create` |
| New text post | Opens the text post dialog | client side |
| Schedule media posts | Goes to the Media Library | `GET /social/library` |

Note: the button "Delete everywhere" is in the HTML, but the script changes its label to "Delete from Facebook too" or "Delete from YouTube too", and shows it only for those two platforms.

### Text post dialog (New text post)
- **Post to**: checkboxes for each active account. Instagram and YouTube are not allowed for text posts.
- **When** (date and time, required, must be in the future).
- **Text** (required, max 2000 characters).
- **Hashtags** (max 500 characters, placeholder `#brand`).
- **WhatsApp box** (only when a WhatsApp account is ticked): **Approved template** (required), **Customer groups** (multi-select, or **Send to all contacts instead**), and **Use the text as template variable**.
- **Schedule** button. Posts to `POST /social/text-post` with `social.create`.

### Step by step
**Task: Cancel a scheduled post**
1. Click the post chip. Click **Cancel post**. Confirm.
2. The post shows Cancelled. It does not go out.

**Task: Reschedule a post**
1. Click the chip. In **Reschedule to**, pick a future date and time.
2. Click **Save new time**. The toast says "Post rescheduled."

**Task: Publish a post now**
1. Click the chip. Click **Publish now**.
2. Wait. The dialog shows the progress. The result is the toast and the status.

**Task: Retry a failed post**
1. Click the failed chip. Read the Error text.
2. Fix the cause (for example reconnect the account). Click **Retry now**.

**Task: Write a text post**
1. Click **New text post**. Tick one or more accounts.
2. Pick a future time, write the text, and add hashtags.
3. For WhatsApp, pick the template and the audience.
4. Click **Schedule**. The page shows "Post scheduled."

### Rules and limits
- Calendar data: a start and end date (YYYY-MM-DD) are required. At most 1000 posts are returned per request.
- Times are entered in the client's time zone and stored in UTC.
- Cancel works only for scheduled or failed posts ("Only scheduled or failed posts can be cancelled.").
- Retry works only for failed posts ("Only failed posts can be retried.").
- Reschedule works for scheduled, failed or cancelled posts. The time must be in the future ("Choose a time in the future.").
- A post that is publishing right now cannot be deleted ("This post is being published right now. Try again in a minute.").
- Delete everywhere works only where the platform supports it: Facebook and YouTube. Instagram, LinkedIn and WhatsApp return "... does not allow deleting from here. Delete the post in the app itself, then remove it from the calendar."
- When the last target of a post is removed, the post is removed too. Otherwise the post status is updated from its targets.
- Text posts: at least one account, text required, future time, and no Instagram or YouTube accounts ("Instagram needs a photo or video. Use the Media Library for it.").
- WhatsApp: an approved template and either customer groups or "all contacts" are required ("Choose an approved WhatsApp template for the broadcast." / "Choose who receives the WhatsApp broadcast (a customer group or all contacts).").
- Activity log (module `social`): `social_target_cancelled`, `social_target_deleted` (with on_platform flag), `social_target_rescheduled`, `social_target_retried`, and the publish outcomes `social_publish_published`, `social_publish_retried`, `social_publish_failed`.

### If something goes wrong
- "Post not found." (404) on any action: the post was removed.
- "This post can no longer be rescheduled." Its status changed (for example it is publishing or published).
- "Could not delete it from the platform. Please try again." The live post was not removed, so the calendar keeps it.
- "Account login expired. Reconnect it in Social Accounts." The token expired. Reconnect the account.
- "Account needs to be reconnected." The account is not active.

---

## Social Scheduler > AI Content Planner
> **Pre-requisites**
> - `social.view` to see the page. `social.create` to plan, make pictures, edit, remove, and approve.
> - An AI key saved in Social Setup (Claude, OpenAI or the app AI, chosen in the AI section). The Plan and Send buttons stay disabled until it is set.
> - A picture AI key: an OpenAI key (image model `gpt-image-1`) or a Gemini key (`gemini-2.5-flash-image`). The code uses OpenAI first when its key is set. How it falls back to Gemini was not verified.
> - At least one connected active Instagram or Facebook account. The planner works only for these two.
> - The same cron `social:publish` as the calendar, for the scheduled posts.

**Where:** `/social/planner` | **Permission:** `social.view` (page and data), `social.create` (actions) | **Controllers:** `SocialPlanner::index`, `create`, `quick`, `data`, `makeImage`, `image`, `updateItem`, `rejectItem`, `approve`

The planner writes a plan of posts for several days. Each post has a topic, caption, hashtags and a picture made by AI. You review and edit the posts, then approve the plan. Approval schedules every post like any other post.

### What you see on the screen
- A quick chat box for one post: type what you want, the AI asks a question if needed, then makes a one-post plan. **Send** button.
- The plan form:
  - **Category** (required, for example "Real estate" or "Fitness studio").
  - **What should this week do?** (brief, max 1500 characters).
  - **Days** (1 to 14, default 7).
  - **Start date** (default tomorrow).
  - **Post time** (default 10:00, format HH:MM).
  - **Language**: English, Hindi, Marathi, Hinglish.
  - **Tone**: Friendly (default), Professional, Funny, Inspiring, Urgent.
  - **Post to**: checkboxes for connected Instagram and Facebook accounts.
  - **Plan and make pictures** button.
- A review panel with the plan title and status, and a card for each day:
  - Day number and date (and "scheduled" or "removed" after approval).
  - Topic, Caption, Hashtags, and Picture description (English) fields.
  - Picture preview (after a picture is made), and buttons Preview, Save text, Make picture / Remake picture, Remove.
- Footer buttons: **Make missing pictures** and **Approve and schedule**.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Send (quick chat) | One chat turn. The AI asks a question or creates a one-post plan. | `POST /social/planner/quick`, `social.create` |
| Plan and make pictures | Creates the plan (captions for every day). Pictures are made after that, one request per picture. | `POST /social/planner`, `social.create` |
| Make missing pictures | Makes a picture for every post that is planned or failed, one after another | `POST /social/planner/items/{id}/image` for each, `social.create` |
| Preview | Shows the picture with its caption, as it would look | `GET /social/planner/items/{id}/image`, `social.view` |
| Save text | Saves topic, caption, hashtags and picture description | `POST /social/planner/items/{id}/update`, `social.create` |
| Make picture / Remake picture | Makes or remakes the picture from the picture description | `POST /social/planner/items/{id}/image`, `social.create` |
| Remove (confirm) | Removes this day from the plan | `POST /social/planner/items/{id}/reject`, `social.create` |
| Approve and schedule (confirm) | Schedules every post of the plan | `POST /social/planner/{id}/approve`, `social.create` |
| AI setup / Social Setup link | Opens the AI section of Social Setup | `GET /social/setup` |
| Connect one | Opens Accounts | `GET /social/accounts` |

### Step by step
**Task: Plan a week of posts**
1. Open **Social Scheduler > AI Content Planner**.
2. Enter the category and the brief. Set the days, start date, post time, language and tone.
3. Tick the Instagram or Facebook accounts.
4. Click **Plan and make pictures**. Wait for the plan. Pictures are made in turn.
5. Review each day. Edit the text or picture description, then click **Save text** or **Make picture**.
6. Click **Make missing pictures** if any picture is missing.
7. Click **Approve and schedule**. Confirm. The posts are scheduled.

**Task: Post one thing today with the quick chat**
1. Type what you want to post and click **Send**.
2. Answer the AI's question if it asks one. It then makes a one-post plan.
3. Review, make the picture, and approve as above.

### Rules and limits
- Days: 1 to 14 (any larger number is reduced to 14).
- Post time must be HH:MM. Start date is required.
- Category is required. At least one active Instagram or Facebook account is required.
- Each day of the plan is one post. Every connected account in the plan gets that post.
- Approve needs every non-removed post to have a picture. A missing picture stops approval, and the message names the day.
- Approved plans cannot be approved again ("This plan is already approved.").
- Edits are blocked after approval.
- Approve creates a local media asset for each picture, then schedules through the normal scheduler. So the 5-time-slots-per-day limit, the duplicate-file rule and the Instagram picture rule all apply.
- A "post today" item whose time has passed is moved to two minutes from now, so it still goes out.
- Pictures are PNG or JPEG, stored in the app.
- Activity log (module `social`): `social_ai_plan_created`, `social_ai_plan_approved`, `social_ai_plan_image` (per picture).

### If something goes wrong
- "Enter the category of the posts, like \"Real estate\" or \"Fitness studio\"." / "Choose a start date." / "Enter the posting time like 10:00."
- "Choose at least one connected Instagram or Facebook account." / "The planner makes picture posts for Instagram and Facebook only."
- "The AI returned an unexpected plan. Please try again." (502) when the AI reply cannot be read.
- "Tell me what you want to post." (quick chat empty)
- "This post is already ..." when making a picture for a post that is approved or removed.
- "The topic and caption cannot be empty." (save text)
- "Day N has no picture yet. Make it, or remove that post, then approve." (approve)
- "There is nothing to approve." (all posts removed)
- "The picture file is missing. Make it again." when a stored picture file was lost.
- "Nothing was scheduled. ..." when every day fails the scheduler rules (the reason is listed).

---

## Social Scheduler > Media Library
> **Pre-requisites**
> - `social.view` to see the library. `social.create` to add, scan, or remove folders and to schedule.
> - Google Drive service account key saved in Social Setup. The page then shows "Share your Google Drive folder (Viewer access) with <service account email>".
> - The Drive folder shared with the service account email as Viewer.
> - At least one connected account before you can schedule.

**Where:** `/social/library` | **Permission:** `social.view` (page, preview, thumbnails), `social.create` (folders and scheduling) | **Controllers:** `Social::library`, `addFolder`, `scanFolder`, `removeFolder`, `schedule`, `captions`, `fileCaptions`, `reelScript`, `rewriteCaption`, `mediaFile`, `mediaThumb`

The Media Library lists the photos and videos from your Google Drive folders. You pick files and schedule them as posts. AI can write captions, a reel script, or rewrite a caption.

### What you see on the screen
- A notice if Drive is not ready (with the service account email to share with).
- **Google Drive folders** card:
  - Add folder form (only when Drive is ready): a Drive folder link or ID, and **Add folder**.
  - A row for each folder with **Open in Drive**, **Scan for new files**, and **Remove**.
- **Media** card:
  - Count of files.
  - **Type filter**: All files, Photos, Videos.
  - **Select all** checkbox.
  - Grid / List view buttons.
  - **Schedule selected (n)** button (disabled until at least one file is selected).
  - File cards with a thumbnail. Files already in a post show a **Scheduled** badge and cannot be selected.
  - Clicking a thumbnail opens the **Preview** dialog (previous and next buttons, video playback).
- **Schedule** dialog (opens from Schedule selected):
  - **Post to**: checkboxes for active accounts.
  - WhatsApp box (only when WhatsApp is ticked): Approved template, Send to customer groups, Send to all contacts instead, Use the post caption as template variable.
  - **Start date** (default tomorrow) and **Posting times each day** (comma separated, default `10:00`).
  - **AI captions** panel (shows the AI provider name): topic (optional), Language, Tone, **Write a caption for every file**, and a review list with each file's title, caption and hashtags.
  - **Shared caption** (used for files without their own caption; `{title}` is the file name) and **Hashtags**.
  - **Schedule** button.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Add folder | Adds a Drive folder and imports its files | `POST /social/folders`, `social.create` |
| Open in Drive | Opens the folder in Google Drive | external link |
| Scan for new files | Re-reads the folder and imports new files | `POST /social/folders/{id}/scan`, `social.create` |
| Remove (confirm) | Removes the folder from the library | `POST /social/folders/{id}/delete`, `social.create` |
| Type filter / Select all / Grid / List | View changes only | client side |
| Schedule selected (n) | Opens the Schedule dialog with the selected files | client side |
| Preview / previous / next | Plays or shows the file | `GET /social/library/file/{id}`, `GET /social/library/thumb/{id}`, `social.view` |
| Suggest | AI writes captions for the chosen platform (hook, caption, hashtags) for one file | `POST /social/ai/file-captions` or `POST /social/ai/captions`, `social.create` |
| Write script | AI writes a reel or short script. Platform: Instagram Reel, YouTube Short, Facebook, LinkedIn. Length: 15, 30, 45 or 60 seconds. | `POST /social/ai/script`, `social.create` |
| Rewrite with AI | Changes the caption: Make it shorter, Make it longer, Stronger first line, Fix spelling and grammar, Change tone | `POST /social/ai/rewrite`, `social.create` |
| Write a caption for every file | AI writes captions for every selected file, one by one, for the ticked platforms | `POST /social/ai/file-captions` per file, `social.create` |
| Schedule (dialog) | Schedules the selected files to the chosen accounts and times | `POST /social/schedule`, `social.create` |

Language options for AI: English, Hindi, Marathi, Hinglish. Tone options: Friendly, Professional, Funny, Inspiring, Urgent.

### Step by step
**Task: Add a Drive folder**
1. Share the Drive folder with the service account email (Viewer).
2. Open **Social Scheduler > Media Library**. Paste the folder link in the Add folder box.
3. Click **Add folder**. The toast reports how many new files were found.

**Task: Schedule several files at once**
1. Tick the files (or **Select all**). Click **Schedule selected (n)**.
2. Tick the accounts. For WhatsApp, pick the template and audience.
3. Set the start date and posting times (for example `10:00, 18:00`).
4. Optional: write captions with AI, or type a shared caption and hashtags.
5. Click **Schedule**. The page goes to the calendar.

### Rules and limits
- A Drive folder is a folder link or a folder ID. Adding a folder already in the list is refused ("This folder is already added.").
- Scan imports new files. Existing files are updated. Files already in a post are kept.
- Videos: MP4 or MOV recommended. A video longer than 90 seconds, or shorter than 3 seconds, or not vertical (9:16 advice) is flagged as not Reel-ready. These are advisory flags. A file larger than 1 GB is flagged.
- Instagram photos must be between 4:5 (portrait) and 1.91:1 (wide). The scheduler refuses other sizes at schedule time, and names the file and its size.
- YouTube accepts videos only. A photo in the selection stops the schedule.
- Up to 100 files can be scheduled in one request.
- A file already scheduled (in a post that is not failed) is skipped ("already scheduled").
- Each file takes the next time slot. Slots follow the posting times in order. After the last time of a day, the next file goes to the next day.
- Times are in the client's time zone. A slot in the past is skipped ("time is in the past").
- No more than 5 posting times per day for each account.
- Caption limit per platform in the AI panel: Instagram 2200, Facebook 5000, YouTube 5000, LinkedIn 3000. The server stores up to 2200 characters per caption and 100 characters for a title.
- Hashtags: up to 500 characters.
- Picture upload, picture from a link and AI picture helpers exist in the service, but no button on this page uses them. They are reached through the API only.
- Activity log (module `social`): `social_folder_added`, `social_folder_removed`, `social_bulk_scheduled`, and AI actions `social_ai_captions`, `social_ai_script`, `social_ai_rewrite`, `social_ai_file_captions`.
- Not verified: whether removing a folder also removes the files of that folder that are already scheduled.

### If something goes wrong
- "Google Drive is not set up on this platform yet. Ask the administrator." (503) when no Drive key is saved.
- "Paste a Google Drive folder link or folder id." (422) when the box is not a folder link or ID.
- "Folder not found." (404).
- "Select at least one file and one account." / "You can schedule at most 100 files at once." / "Add at least one posting time, like 10:00." / "At most 5 posts per account per day." / "Choose a valid start date."
- "One of the selected accounts is not connected anymore."
- "YouTube needs videos. ... is a photo; untick the YouTube account or choose only videos."
- "Instagram needs a picture between 4:5 (portrait) and 1.91:1 (wide). ... is WxH; crop it, or untick the Instagram account."
- "Nothing was scheduled. ..." with up to three reasons.
- "The file could not be loaded from Google Drive." (502) when the preview cannot be streamed.
- "Choose a template" or "Choose who receives the WhatsApp broadcast" when the WhatsApp options are missing.

---

## Social Scheduler > Accounts
> **Pre-requisites**
> - `social.accounts` to see the page and connect, disconnect or set up accounts.
> - App credentials saved in Social Setup for each platform you want: Meta App ID and Secret (Facebook and Instagram), Google client ID and secret (YouTube), LinkedIn client ID and secret (LinkedIn). Without them, the page shows "Set up ..." buttons instead of "Connect ...".
> - Facebook: the Page must be linked to an Instagram Business or Creator account for Instagram to post.
> - The public site must use https for the login redirects (Setup shows the redirect URLs to copy).

**Where:** `/social/accounts` | **Permission:** `social.accounts` | **Controllers:** `SocialAccounts::index`, `connect`, `callback`, `connectToken`, `connectYouTubeToken`, `disconnect`

This page connects and disconnects the social accounts that the scheduler posts to.

### What you see on the screen
- Header buttons per platform: **Connect Facebook & Instagram**, **Connect YouTube**, **Connect LinkedIn** (when set up), or **Set up ...** (when not set up).
- A warning when any login is not set up, with a link to Social Setup.
- A note: paste a Page token or a YouTube refresh token on Social Setup.
- **Connected accounts** card: table with Platform, Name, Status, Connected, and actions.
- Each row: **Open on ...** (external link to the platform profile or page) and **Disconnect**.
- The WhatsApp broadcast row is created automatically. Its "Open on WhatsApp" link goes to Campaigns.
- Empty state: "No accounts connected yet."

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Connect Facebook & Instagram | Starts the Facebook login, then the Page choice. Saves the Pages and Instagram accounts. | `GET /social/accounts/connect/facebook` then callback, `social.accounts` |
| Connect YouTube | Starts the Google login for YouTube | `GET /social/accounts/connect/youtube` then callback, `social.accounts` |
| Connect LinkedIn | Starts the LinkedIn login | `GET /social/accounts/connect/linkedin` then callback, `social.accounts` |
| Set up ... | Opens Social Setup for that platform | `GET /social/setup` |
| Open on ... | Opens the account on its platform in a new tab (WhatsApp opens Campaigns) | external link or `/campaigns` |
| Disconnect (confirm) | Removes the account from the scheduler. Blocked while it has scheduled or publishing posts. | `POST /social/accounts/{id}/disconnect`, `social.accounts` |

Paste-token forms (Facebook Page token and YouTube refresh token) are on Social Setup, not on this page: `POST /social/accounts/token` and `POST /social/accounts/youtube-token`.

### Step by step
**Task: Connect Facebook and Instagram**
1. Click **Connect Facebook & Instagram**. Log in to Facebook.
2. Choose the Pages to connect. Allow the requested permissions.
3. Return to the page. The toast says "N account(s) connected."

**Task: Disconnect an account**
1. Cancel or finish its scheduled posts on the calendar first.
2. Click **Disconnect** on the row. Confirm.
3. The toast says "Account disconnected."

### Rules and limits
- Facebook permissions asked: pages_show_list, pages_manage_posts, pages_read_engagement, instagram_basic, instagram_content_publish.
- The login state is checked against the session. A mismatch shows "The login session expired. Please try connecting again."
- A cancelled login shows "The login was cancelled."
- Connecting the same Page or account again updates the existing row. It does not add a duplicate.
- Tokens are stored and never shown on the page.
- Disconnect is blocked while the account has scheduled or publishing posts. The message gives the number of posts.
- Activity log (module `social`): `social_accounts_connected`, `social_account_disconnected`.

### If something goes wrong
- "This login is not set up yet. Ask the administrator to add the app credentials." (Connect with no credentials.)
- "Unknown platform."
- "Facebook login is not set up yet." (503)
- "Facebook did not accept the login. Please try again." / "Could not complete the Facebook connection. Please try again."
- "No Facebook Pages were found. Select at least one Page when Facebook asks."
- "This account still has N scheduled post(s). Cancel them first." (409 on disconnect)
- "Enter the access token and the numeric Facebook Page ID." (paste token)
- "Facebook did not accept this token for that Page. The token may have expired, or it lacks Page permissions."

---

## Social Scheduler > Social Setup
> **Pre-requisites**
> - `social.accounts` to open and save.
> - A public https site address for the OAuth redirects. The page shows whether this is true.
> - The cron command shown on the page (`php spark social:publish`) set to run every minute. The page shows when the last publish ran.

**Where:** `/social/setup` | **Permission:** `social.accounts` | **Controllers:** `SocialSetup::index`, `save`, `check`

Social Setup stores the app credentials for the social platforms, the Google Drive key and the AI key. You can enter them here, without editing the server file.

### What you see on the screen
- Header: **Guide** and **Connect accounts**.
- A platform selector and one panel per platform:
  - **Facebook & Instagram**: Meta App ID (plain), Meta App Secret (secret), **Test**, redirect URL with **Copy**, help link.
  - **YouTube**: Google client ID, client secret, redirect URL with **Copy**, help link.
  - **LinkedIn**: LinkedIn client ID, client secret, redirect URL with **Copy**.
  - **Google Drive**: service account key (JSON, secret), **Test**, service account email with **Copy**, help link ("How do I get this key?").
  - **AI captions and images**: **Test**, provider dropdown (Gemini (app AI), Claude, OpenAI), Claude key and model (Sonnet 5.5 Recommended, Haiku 5.5, Opus 5.5), OpenAI key and model (default `gpt-4o-mini`).
  - **Connect with token** panel: Facebook Page ID and Page access token (**Connect Page**), and YouTube refresh token (**Connect YouTube**).
  - **Publish even when nobody has the app open**: the cron command, a Copy button, and the last publish time.
- Readiness indicators for Facebook, YouTube, LinkedIn and Drive.
- **Save setup** button.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Save setup | Saves the changed fields. A blank secret box keeps the saved value. | `POST /social/setup`, `social.accounts` |
| Test (Meta) | Checks the App ID and Secret with Meta | `POST /social/setup/check/meta`, `social.accounts` |
| Test (Drive) | Checks that the Drive key can log in | `POST /social/setup/check/drive`, `social.accounts` |
| Test (AI) | Sends a short test to the AI provider | `POST /social/setup/check/ai`, `social.accounts` |
| Reveal (eye) | Shows or hides a typed secret | client side |
| Copy | Copies the redirect URL, the service account email or the cron command | client side |
| Connect Page | Saves a Facebook Page ID and token, and connects the Page | `POST /social/accounts/token`, `social.accounts` |
| Connect YouTube | Saves a YouTube refresh token and connects the channel | `POST /social/accounts/youtube-token`, `social.accounts` |
| Where do I find these? / How do I get this key? | Opens the help text | client side |

### Fields saved
Meta App ID, Meta App Secret, Google client ID, Google client secret, LinkedIn client ID, LinkedIn client secret, Drive service account key (JSON), AI caption provider, Claude API key, Claude model, OpenAI API key, OpenAI model. Secrets are never sent back to the browser.

### Rules and limits
- A blank secret field keeps the saved value. A blank plain field is cleared.
- The Drive key must be a JSON file that contains client_email and private_key.
- The AI provider must be Gemini, Claude or OpenAI.
- Each value is limited to 8000 characters.
- Activity log (module `social`): `social_setup_saved`, with the names of the changed fields only. Values are never logged.
- The Meta test uses a 20-second timeout.

### If something goes wrong
- "That is not a valid Google service account key file." (422)
- "Choose Gemini, Claude or OpenAI for the caption AI." (422)
- "One of the values is too long." (422)
- "Save the Meta App ID and App Secret first." (422 on the Meta test)
- "Meta rejected this App ID / App Secret pair." (422)
- "Could not reach Meta. Please try again." (502)
- "Add the Google service account key first." (422 on the Drive test)
- "Google rejected the service account key. Check that the Drive API is enabled." (422)
- The publish time shows an old value: the cron is not running, or the app has not been opened in a while. Check the cron command.

---

## Ads > Campaigns
> **Pre-requisites**
> - `ads.view` to see the list. `ads.create` for New campaign. `ads.activate` for Review and launch, Pause and End (these spend real money in live mode). `ads.accounts` for Ad settings.
> - A daily budget limit set in Ad settings. Without it nothing can be launched.
> - AI key for the wizard (the wizard uses the same AI as Social Setup).
> - Live mode only: ad account ID, Facebook Page ID, WhatsApp number and access token in Ad settings, plus the cron `ads:sync` every 30 minutes (per project notes).
> - Note from the code: the live path has not been run against Meta yet. It needs approved ads_management access and a test ad account. Test mode works without it.

**Where:** `/ads` | **Permission:** `ads.view` (page), `ads.activate` (row actions) | **Controllers:** `Ads::index`, `Ads::summary`, `Ads::launch`, `Ads::pause`, `Ads::end`

Ads are Click-to-WhatsApp campaigns. A customer taps the ad and starts a WhatsApp chat. This page lists the campaigns and their numbers, and lets you launch, pause or end them.

### What you see on the screen
- Header buttons: **Ad settings** (with `ads.accounts`) and **New campaign** (with `ads.create`).
- A test mode notice when mode is test: "Test mode is on: campaigns are not sent to Meta and no money is spent. A person with ad settings access can switch to live mode in Ad settings."
- A table: Name (with a **Test** badge for test campaigns and the last error in red), Status (badge), Daily budget, Spent, Chats, Cost per chat, Actions (only with `ads.activate`).
- Chats are the number of WhatsApp conversations started from the ad. Cost per chat is spend divided by chats.
- Empty state: "No campaigns yet. Click New campaign and the AI will build one from your website."

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| New campaign | Opens the wizard | `GET /ads/new`, `ads.create` |
| Ad settings | Opens the settings page | `GET /ads/settings`, `ads.accounts` |
| Review & launch (draft, paused or error campaigns) | Shows the summary, then asks you to confirm Launch | `GET /ads/{id}/summary`, then `POST /ads/{id}/launch`, `ads.activate` |
| Pause (active campaigns, confirm) | Pauses the campaign | `POST /ads/{id}/pause`, `ads.activate` |
| End (active or paused campaigns, confirm) | Ends the campaign. It cannot be started again. | `POST /ads/{id}/end`, `ads.activate` |

### Step by step
**Task: Launch a campaign that is ready**
1. Click **Review & launch** on the row.
2. Read the summary: the ad, where and who it reaches, daily budget, most you can spend, and mode.
3. If a problem is listed, fix it in the wizard and try again.
4. Click **Launch**. The page reloads with the status.

**Task: Pause a campaign**
1. Click **Pause**. Confirm. The status becomes Paused.

**Task: End a campaign**
1. Click **End**. Confirm. The campaign cannot be restarted.

### Rules and limits
- Status values used in the code: draft, active, paused, error, ended, rejected.
- Review & launch shows for draft, paused and error campaigns. Pause shows for active. End shows for active and paused.
- A campaign that is active or ended cannot be launched again.
- Pause and End set the status in this app. In live mode they also set the Meta campaign to PAUSED.
- Launch always creates the campaign paused on Meta first, then sets it active. Test mode creates only local records with fake IDs.
- Metrics: spend, chats, and cost per chat come from the daily numbers. In test mode campaigns have no numbers.
- Live sync (`ads:sync`, every 30 minutes): reads status and the daily numbers for live campaigns that are active or paused. It skips test campaigns.
- Alerts (in-app notifications, sent to the campaign creator):
  - "Ad rejected" when Meta rejects an ad (status becomes rejected).
  - "Ad spend near your limit" once a day when today's spend reaches 90% of the daily cap.
  - "Ads could not be checked" once a day when Meta cannot be read (usually an expired token).
- The AI never changes spend. The budget is always set by you, and checked against the cap.
- Activity log (module `ads`): `launch`, `launch_failed`, pause (`pause`) and end (`end`) with the new status, and `sync` on a status change.

### If something goes wrong
- "Campaign not found." (404).
- "This campaign is already active." / "This campaign is already ended." (409).
- "Connect your ad account in Ads settings first." (live mode without a connection).
- "Pick the ad text to run." / "Replace the [placeholder] text in your ad before launching." / "Choose where the ad should be shown." / "Pick a published post to boost. Ads from a new photo are not supported yet." (live).
- "Set a maximum daily ad budget in Ads settings before launching." / "The daily budget is above your limit of ...".
- A row with a red message under the name: the last error from launch or sync. Fix the cause and launch again.

---

## Ads > New campaign (wizard)
> **Pre-requisites**
> - `ads.create` to open the wizard and save a draft. `ads.activate` to launch.
> - A maximum daily ad budget in Ad settings (the wizard warns if it is not set).
> - An AI key saved in Social Setup (the wizard writes the ads with it).
> - A public https website to read (or fill the fields by hand).
> - Live mode only: the connection in Ad settings, and a published Facebook post to boost.

**Where:** `/ads/new` | **Permission:** `ads.create` (steps 1 and 2 and save draft), `ads.activate` (launch) | **Controllers:** `Ads::create`, `Ads::brief`, `Ads::generate`, `Ads::saveDraft`, `Ads::summary`, `Ads::launch`

The wizard builds a campaign in three steps. It reads your website, the AI writes the ads and the audience, you review and launch.

### What you see on the screen
- Step 1, **Tell the AI about your business**:
  - **Website** (link) and **Read my website** button. A note shows what was read.
  - The brief fields, filled from the page.
  - **Campaign name** (suggested from the page title).
  - **Daily budget** (default: the budget of your best past campaign, or 500 in the account currency. Capped at your daily limit.) A note shows the limit.
  - **City**, **Language** (English, Hindi, Marathi, Hinglish), **Start date**, **End date**.
  - **Generate campaign** button.
- Step 2, **Choose your ad** and **Who will see it**:
  - Up to 3 ad variants to choose from. Each has a headline (max 40 characters) and primary text (max 125 characters).
  - **Preview** of the chosen ad.
  - **Countries**, **Cities**, **Age min** and **Age max** (18 to 65), **Gender** (all, male, female), **Interests**.
  - A note on special ad categories (credit, employment, housing, social issues).
  - **Back** and **Save and review** buttons.
- Step 3, **Review and launch**:
  - Summary rows: Ad, Where, Who, Daily budget, Most you can spend, Mode.
  - A problems list. While problems exist, the launch button is disabled.
  - **Launch campaign** button (with `ads.activate`).

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Read my website | Reads the page and fills the brief and the defaults | `POST /ads/brief`, `ads.create` |
| Generate campaign | The AI writes up to 3 ad variants and the audience. Needs a name and a budget above zero. | `POST /ads/generate`, `ads.create` |
| Back (step 2) | Returns to step 1 | client side |
| Save and review | Saves the draft (nothing is sent to Meta) and opens the review | `POST /ads/draft`, `ads.create` |
| Back (step 3) | Returns to step 2 | client side |
| Launch campaign (confirm) | Launches the saved draft. Shows the problems if any. | `POST /ads/{id}/launch`, `ads.activate` |

### Step by step
**Task: Build and launch a campaign**
1. Open **Ads > Campaigns**, then **New campaign**.
2. Enter your website and click **Read my website**. Check the name, the city and the dates.
3. Enter the daily budget. It must be above zero and within your limit.
4. Click **Generate campaign**. Wait for the variants.
5. Pick a variant. Check the audience. Edit the countries and ages if needed.
6. Click **Save and review**.
7. Read the summary. Fix any listed problem (for example replace a `[placeholder]` in the text).
8. Click **Launch campaign** and confirm.

### Rules and limits
- The brief reads only https pages. The read is protected against internal addresses (SSRF guard), and every redirect is checked. Redirects are followed up to 3 times. The page is read up to 1.5 MB, with a 10-second timeout.
- Headlines: max 40 characters. Primary text: max 125 characters. Cut at a word boundary.
- Call to action is always WhatsApp message.
- Claims the code bans are removed (for example "guarantee", "guaranteed", "free money", "get rich", "miracle", "cure"). The AI is told to use [placeholders] for facts you must fill in.
- Launch is refused while any `[placeholder]` text remains.
- Budget: must be above zero and no more than the daily limit. Drafts are checked too.
- Audience: needs at least one country or city. Ages are kept between 18 and 65. Gender is all, male or female.
- Targeting in live v1: countries, age and gender. Cities and interests need Meta targeting search, so they are not sent in live mode (per the code comments).
- Most you can spend = daily budget x days. Meta can spend up to 25% more on one day. Without an end date the summary says it keeps spending daily until paused.
- Test mode (default): nothing is sent to Meta and nothing is spent.
- Live mode: the campaign, ad set and ad are created paused on Meta, then set active. A published post must be chosen to boost. New photos are not supported in live v1.
- Activity log (module `ads`): the draft save (`create`), `launch`, `launch_failed`.

### If something goes wrong
- "Enter a campaign name." / "Enter a daily budget greater than zero." / "The daily budget is above your limit of ..." (draft and generate).
- "Add at least one ad text." (draft without ad text).
- "The draft could not be saved. Please try again." (500)
- "The AI did not return usable ads. Please try again." (502). Click **Generate campaign** again.
- The read-page error: "We could not read that page. Check the link and try again." or "We could not open that page. Check the link and try again." Fill the fields by hand instead.
- "Choose at least one country for the ad." (live)
- A failed launch on Meta saves the error text in the campaign's error line (the Meta message is cut to 255 characters), and the status becomes error.

---

## Ads > Ad settings
> **Pre-requisites**
> - `ads.accounts` to open and save.
> - For live mode: an ad account ID, a Facebook Page ID, a WhatsApp number and an access token from Meta, with ads permission. Meta-side approval is needed for live use.

**Where:** `/ads/settings` | **Permission:** `ads.accounts` | **Controllers:** `Ads::settings`, `Ads::saveSettings`

Ad settings hold the daily budget limit, the test or live mode, and the Meta connection.

### What you see on the screen
- **Maximum daily budget per campaign (INR)**: the limit. Campaigns cannot go above it.
- **Mode**: Test (default) or Live.
- **Ad account ID** (digits, with or without the `act_` prefix).
- **Facebook Page ID** (digits).
- **WhatsApp number for the ad** (with country code, digits only).
- **Access token** (password box). A saved token is never shown. Leave it blank to keep it.
- **Save settings** button.

### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Save settings | Saves all fields. A blank token keeps the saved token. | `POST /ads/settings`, `ads.accounts` |

### Step by step
**Task: Set the daily limit and turn on test mode**
1. Open **Ads > Ad settings**.
2. Enter the daily limit (for example 500). Keep Mode on Test.
3. Click **Save settings**. The toast says "Ad settings saved."

**Task: Connect live mode**
1. Enter the ad account ID, Page ID, WhatsApp number and access token.
2. Set Mode to Live. Click **Save settings**.
3. Launch one campaign only after checking the summary. Live campaigns spend real money.

### Rules and limits
- The daily limit is 0 to 10,000,000. A limit of 0 means no campaign can be launched.
- The access token is stored encrypted and is never sent back to the browser.
- Ad account ID: digits, 5 to 30 characters, with an optional `act_` prefix.
- Page ID: digits, 5 to 30 characters.
- WhatsApp number: 8 to 15 digits. Other characters are removed.
- Token: up to 1000 characters.
- Activity log (module `ads`): `update` ("Ad settings updated") with the old and new limit, the mode, and whether the token changed. The token value is not logged.

### If something goes wrong
- "Please fix the highlighted fields." with a message under each field:
  - "Enter a daily limit between 0 and 10,000,000."
  - "Choose test or live mode."
  - "The ad account ID is digits only, for example 1234567890."
  - "The Facebook Page ID is digits only."
  - "Enter the WhatsApp number with country code, digits only."
  - "That access token is too long."
- Live campaigns show "Connect your ad account in Ads settings first." until the connection is saved.
- Spend and status alerts stop when Meta cannot be read. Reconnect the ad account (new token) to restore them.

## Analytics > Analytics (WhatsApp and Email tabs)
> **Pre-requisites**
> - Permission `reports.view` to open the page. `reports.export` for the Excel and Print buttons.
> - WhatsApp numbers come only from campaign sends (messages with a campaign_id). No campaign sends means empty WhatsApp tables.
> - Email numbers come from the `email_logs` table. No email sends means empty Email tables.
> - Cron `queue:process` must run for Pending and Queued counts to move to Sent or Failed.
**Where:** `/analytics` | **Permission:** `reports.view` | **Controller:** `Analytics::index` (chart JSON: `Analytics::data` at `/analytics/data`)
One screen with two tabs for campaign results. The WhatsApp tab shows campaign delivery. The Email tab shows email campaigns plus single, bulk and drip sends.
### What you see on the screen
- **Tab switch:** WhatsApp (`?tab=whatsapp`) and Email (`?tab=email`). Any other tab value opens WhatsApp.
- **Filter bar:** From (date), To (date), Campaign dropdown ("All campaigns" plus the campaigns in the list), Apply, Reset.
- **Default dates:** If From is empty, it is the first day of the current month. If To is empty, it is today in the app timezone. If the dates are reversed, they are swapped.
- **WhatsApp tab note:** campaign sends in the selected dates only. Inbox chat is not included. A reply counts only after that campaign was sent.
- **WhatsApp "Delivery" cards:** Sent (campaign messages), Delivered (% of sent), Read (% of delivered), Failed (% of attempts), Pending (still in queue), Replies (after the campaign send).
- **Daily delivery chart** (daily Sent, Delivered and Failed).
- **Status mix chart** (Pending, Sent only, Delivered only, Read, Failed).
- **Campaigns in this period table:** Campaign (name links to the campaign page, plus a Filter link), Sent, Delivered (with delivery %), Read, Failed, Pending, Replies.
- **Recipients in this period table:** Contact, Mobile, Status (status badge), Campaign (link), Sent, Delivered, Read, Error. Shows the latest 100 rows and the total count ("Showing latest N of M").
- **Email tab note:** opens, clicks and unsubscribes are for emails sent in these dates. Cards include campaigns plus single, bulk and drip sends.
- **Email "Email delivery and engagement" cards:** Sent, Queued (waiting to send), Failed (% of attempts), Opens (open rate), Clicks (click rate), CTOR (clicks divided by opens), Unsubscribed.
- **Daily sends chart** (Sent, Failed, Queued per day) and **Sent, queued, failed chart**.
- **Campaigns in this period table (email):** Campaign (with Filter link), Sent, Queued, Failed, Opens, Clicks, Open rate.
- **Recent sends in this period table:** last 50 email log rows. Columns: Recipient (with kind and a Recipients link), Subject, Status badge, Opens, Clicks, When.
- **Unsubscribed panel:** email address, reason (default text "User requested") and date.
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| WhatsApp / Email tab links | Opens the same date range on the other channel tab. Campaign filter is cleared. | `GET /analytics?tab=` / `reports.view` |
| Apply | Reloads the page with tab, from, to and campaign_id. | `GET /analytics` / `reports.view` |
| Reset | Reloads the same tab and dates with no campaign filter. | `GET /analytics?tab=&from=&to=` / `reports.view` |
| Filter (per campaign row) | Reloads the page filtered to that one campaign. | `GET /analytics?campaign_id=` / `reports.view` |
| Campaign name link (WhatsApp table) | Opens the WhatsApp campaign detail page. | `GET /campaigns/{id}` (permission checked on that screen, not verified here) |
| Contacts Excel | Downloads the recipient list of the selected campaign as a CSV file (despite the label). Button is disabled until a campaign is selected. | `GET /reports/export-excel?type=contacts&channel=whatsapp` / `reports.export` |
| Excel (header) | Downloads the period report as a CSV file (despite the label). | `GET /reports/export-excel` / `reports.export` |
| Print (header) | Downloads a printable HTML file (`{channel}_report_{date}.html`). It does not open the print dialog. | `GET /reports/export-pdf` / `reports.export` |
| Recipients (email row) | Opens the email recipients modal for one email log. | Modal `partials/email_recipients_modal` (endpoint not verified) / `reports.view` |
| Chart JSON | Returns summary and daily data for the same filters (no button). | `GET /analytics/data?channel=whatsapp or email` / `reports.view` |
### Step by step
1. Open **Analytics** from the menu.
2. Choose the **WhatsApp** or **Email** tab.
3. Set **From** and **To**, pick a campaign if needed, and click **Apply**.
4. Read the cards, the charts and the campaign table. Click **Filter** on a row to focus one campaign.
5. Click a campaign name to open its detail page.
6. For a list of recipients of one WhatsApp campaign, select the campaign and click **Contacts Excel**.
7. Click **Excel** or **Print** in the header to export the current filters.

**Task: Export the WhatsApp contact list of one campaign**
1. Select the campaign in the Campaign dropdown and click **Apply**.
2. Click **Contacts Excel**. The file is CSV with columns name, mobile, status, sent_at, delivered_at, read_at, error_message.
### Rules and limits
- WhatsApp figures use only outbound messages with a campaign_id. Inbox chat is excluded.
- WhatsApp Sent = status sent, delivered or read. Delivered = delivered or read. Read = read. Failed = failed. Pending = pending.
- Delivery % = Delivered / Sent. Read % = Read / Delivered. Fail % = Failed / (Sent + Failed). Rates are rounded to 1 decimal place.
- A reply counts only when the contact replied after being sent the campaign.
- Email Opens = logs with open_count above 0. Clicks = logs with click_count above 0. Open rate = Opens / Sent. Click rate = Clicks / Sent. CTOR = Clicks / Opens.
- Email Unsubscribed = rows in `email_unsubscribes` in the date range.
- The recipient preview shows at most 100 rows (`ReportService::RECIPIENT_PREVIEW`).
- The recent email sends table shows at most 50 rows.
- Date ranges are converted from the app timezone to UTC for the query.
- Only the current client database is read. Tenant data does not mix.
- Viewing this page writes no activity log entry. The Excel, Print and Contacts Excel exports write an `export` entry in the `reports` module.
- Contacts Excel with no campaign selected returns HTTP 422 with the text "Select a WhatsApp campaign to export contacts."
- The Excel and Contacts Excel downloads are CSV files, not .xls files.
### If something goes wrong
- Contacts Excel is greyed out: select one campaign in the filter first (tooltip: "Select a campaign in the filter first").
- "No campaign sends in this date range." or "No emails in this date range.": widen the dates or check that the campaign ran in that period.
- Pending or Queued stays high: the `queue:process` worker is not running. See the Background workers section.
- Excel or Print buttons are missing: the user does not have `reports.export`.

## Reports > Reports (menu entry)
> **Pre-requisites**
> - Permission `reports.view`.
**Where:** `/reports` | **Permission:** `reports.view` | **Controller:** `Reports::index`
Plain entry point. It redirects to the Campaign report.
### What you see on the screen
- Nothing. The page redirects to `/reports/campaigns`.
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Menu entry "Reports" | Redirects to the campaign report. | `GET /reports` / `reports.view` |
### Step by step
1. Click **Reports** in the menu. You land on the Campaign report.
### Rules and limits
- If `reports.view` is missing, the user sees the permission denial page.
### If something goes wrong
- Blank or denied page: check `reports.view` for the role.

## Reports > Campaign report (WhatsApp)
> **Pre-requisites**
> - Permission `reports.view`. `reports.export` for the export buttons. `campaigns.create` for the retarget action.
> - WhatsApp campaigns must have been sent in the period.
> - Cron `queue:process` and `campaigns:process` must run for sends to finish.
**Where:** `/reports/campaigns` | **Permission:** `reports.view` | **Controller:** `Reports::campaigns` (tables: `reports/campaigns/data`, `reports/campaigns/recipients-data`)
Campaign-level WhatsApp delivery funnel, daily chart, per-campaign results and recipients. Retarget a funnel stage into a Customer Group and open a new broadcast.
### What you see on the screen
- **Quick date ranges:** Today, 7 days, 30 days, This month, Last month (chips).
- **Filter bar:** From, To, Campaign dropdown ("All campaigns" plus campaigns), Apply, Reset.
- **Cards:** Sent, Delivered (% of sent), Read (% of delivered), Failed (% of attempts), Pending, Replies.
- **Campaign performance funnel:** Total, Sent, Delivered, Opened (read), Clicks (not tracked for WhatsApp, shown without a number). Each stage has a menu (three dots) with retarget segments.
- **Daily delivery chart.**
- **Campaign performance table** (DataTables, server-side): Campaign, Sent, Delivered, Read, Failed, Pending, Replies, and a focus link.
- **Recipients table** (DataTables, server-side): Contact, Mobile, Status, Campaign, Sent, Delivered, Read, Error.
- **Header buttons:** Excel and Print (only with `reports.export`).
- **Contacts Excel** button in the recipients card: only when a campaign is selected.
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Quick range chips (Today, 7 days, 30 days, This month, Last month) | Sets From and To and reloads. | `GET /reports/campaigns` / `reports.view` |
| Apply | Reloads with from, to and campaign_id. | `GET /reports/campaigns` / `reports.view` |
| Reset | Reloads with no filter. | `GET /reports/campaigns` / `reports.view` |
| Funnel stage menu: "Retarget ..." segment items (sent, unsent, delivered, undelivered, read, unread) | Creates or refreshes a Customer Group named "Retarget: <campaign> - <label> (<from> to <to>)" with the matching contacts, then opens the campaign wizard with that group preselected. | `POST /reports/campaigns/retarget` / `reports.view` and `campaigns.create` |
| Campaign name / focus link | Opens campaign detail or focuses the report on one campaign. | `GET /campaigns/{id}`, `GET /reports/campaigns?campaign_id=` |
| Campaign data table (server-side paging, sort, search) | Loads rows in pages. Replies column is not sortable. | `GET /reports/campaigns/data` / `reports.view` |
| Recipients table (server-side) | Lists recipients. Search covers name, mobile, campaign name and status. | `GET /reports/campaigns/recipients-data` / `reports.view` |
| Excel (header) | Downloads campaign delivery as CSV (despite the label). | `GET /reports/export-excel` / `reports.export` |
| Print (header) | Downloads a printable HTML file. | `GET /reports/export-pdf` / `reports.export` |
| Contacts Excel | Downloads recipients of the selected campaign as CSV. | `GET /reports/export-excel?type=contacts` / `reports.export` |
### Step by step
1. Open **Reports > Campaign report**.
2. Pick a quick range or set From and To. Click **Apply**.
3. Read the funnel. Compare Sent, Delivered, Opened.
4. Use the three-dot menu on a funnel stage to pick a retarget segment.

**Task: Retarget contacts who did not open a campaign**
1. Pick the campaign and the dates.
2. Open the three-dot menu on the **Opened** stage and choose the "not opened" segment (the view labels it "WhatsApp contacts who did not open"). It means delivered but not read.
3. The system creates or refreshes a group with the contacts. The campaign wizard opens with that group selected.
4. Finish the new broadcast in the wizard.
### Rules and limits
- Retarget segments (from `ReportService::RETARGET_SEGMENTS`): sent = sent, delivered, read; unsent = pending, queued, failed; delivered = delivered, read; undelivered = pending, queued, sent, failed; read = read; unread = delivered (delivered but not read).
- Retarget needs `campaigns.create` as well as `reports.view`. Without it the response is HTTP 403 "You do not have permission to create campaigns."
- Segment must be one of sent, unsent, delivered, undelivered, read, unread. Otherwise HTTP 422 "Choose a valid retarget segment."
- No contacts in the segment: HTTP 422 "No contacts in this segment."
- Retarget group name is limited to 100 characters. The group is a tag (`tags` table, colour `#0284C7`). If the same name exists, the group is reused and its members are replaced.
- Retarget writes in one DB transaction: old members of the group are removed, then new members are inserted in chunks of 500.
- Retarget writes an activity log entry: action `create`, module `campaigns`.
- Export actions write an activity log entry: action `export`, module `reports`.
- Contacts Excel needs a campaign selected. Without one: HTTP 422 "Select a WhatsApp campaign to export contacts."
- Campaign table and recipient table are paged in SQL (DataTables).
- Permission for the page is checked in the controller (`reports.view`).
### If something goes wrong
- "You do not have permission to create campaigns.": user lacks `campaigns.create`.
- "Could not build the retarget group.": server error. Check the application log.
- "Could not create the customer group.": the tag could not be created.
- Funnel shows "Not tracked for WhatsApp" for the Clicks stage. This is expected.

## Reports > Email report
> **Pre-requisites**
> - Permission `reports.view`. `reports.export` for exports.
> - Email sends must exist in `email_logs` for the period.
> - Opens and clicks need the tracking pixel and link routes (`/emails/track/open`, `/emails/track/click`) to be reached by recipients.
**Where:** `/reports/email` | **Permission:** `reports.view` | **Controller:** `Reports::email` (tables: `reports/email/campaigns-data`, `reports/email/logs-data`)
Email engagement report: funnel, daily sends, campaigns, recent sends and unsubscribes. Same data as the Email tab of Analytics.
### What you see on the screen
- Quick date range chips, From, To, Campaign dropdown, Apply, Reset.
- Cards: Sent, Queued, Failed, Opens, Clicks, CTOR, Unsubscribed (same as the Analytics Email tab).
- Engagement funnel and daily sends chart.
- Campaign performance table (server-side): Campaign, Sent, Queued, Failed, Opens, Clicks, Open rate, focus link.
- Recent sends table (server-side): Recipient, Subject, Status, Opens, Clicks, When. Search covers recipient, subject, kind and status.
- Unsubscribed panel.
- Header buttons: Excel and Print (only with `reports.export`).
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Quick range chips | Sets From and To and reloads. | `GET /reports/email` / `reports.view` |
| Apply | Reloads with from, to and campaign_id. | `GET /reports/email` / `reports.view` |
| Reset | Reloads with no filter. | `GET /reports/email` / `reports.view` |
| Campaign focus link | Filters the report to one campaign. | `GET /reports/email?campaign_id=` / `reports.view` |
| Campaign data table | Loads campaign rows in pages. | `GET /reports/email/campaigns-data` / `reports.view` |
| Recent sends table | Loads email log rows in pages. | `GET /reports/email/logs-data` / `reports.view` |
| Excel (header) | Downloads email report as CSV (despite the label). | `GET /reports/export-excel?channel=email` / `reports.export` |
| Print (header) | Downloads a printable HTML file. | `GET /reports/export-pdf?channel=email` / `reports.export` |
| Recipients link (in recent sends) | Opens the email recipients modal. | Modal (endpoint not verified) / `reports.view` |
### Step by step
1. Open **Reports > Email report**.
2. Set the dates and campaign. Click **Apply**.
3. Read the funnel and the campaign table.
4. Use **Excel** or **Print** to export.
### Rules and limits
- Sent = email_logs rows with status sent. Failed rate = Failed / (Sent + Failed).
- Unique-count wording is used in exports ("Unique opens", "Unique clicks") but the logic counts logs with open_count or click_count above 0.
- The campaign table lists email campaigns. Cards include single, bulk and drip sends (how they are grouped in the table: not verified).
- Unsubscribes are listed from `email_unsubscribes` in the period.
- Export writes an activity log entry: action `export`, module `reports`.
### If something goes wrong
- Opens are zero: the recipient did not load images, or tracking routes are not reachable from the internet.
- Empty tables: no email sends in the period.

## Reports > Delivery report
> **Pre-requisites**
> - Permission `reports.view`.
**Where:** `/reports/delivery` | **Permission:** `reports.view` | **Controller:** `Reports::delivery`
Old URL kept for compatibility. It redirects to Analytics with the same tab and dates.
### What you see on the screen
- Nothing. The page redirects to `/analytics?tab=whatsapp` or `tab=email`.
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Old delivery links | Redirect to Analytics. Keeps from, to and campaign_id. Channel defaults to whatsapp. | `GET /reports/delivery?channel=` / `reports.view` |
### Rules and limits
- Channel must be `whatsapp` or `email`. Any other value opens WhatsApp.
### If something goes wrong
- Old bookmarks still open. Use `/analytics` for new links.

## Reports > Transactions (wallet ledger)
> **Pre-requisites**
> - Permission `reports.view`. `reports.export` for Export.
> - Wallet tables (`wallet_transactions`) must exist. Messages, contacts, campaigns and templates tables are joined for detail columns.
> - Wallet charges come from sent WhatsApp messages (see the Wallet screen).
**Where:** `/reports/transactions` | **Permission:** `reports.view` | **Controller:** `Reports::transactions` (table: `reports/transactions/data`, export: `Reports::transactionsExport`)
WhatsApp wallet ledger: filters, summary by category and country, spend by source and campaign, and the transaction list.
### What you see on the screen
- **Filter bar:** From, To, Type (All, Recharge, Message / deduction, Refund), Category (All, Marketing, Utility, Authentication, Service, Manual), Country (All countries plus countries in the data), Apply, Reset.
- **Default range:** last 30 days (from `filters()`) when dates are empty or invalid.
- **By category** table: Category, Messages, Amount.
- **By country** table: Country, Messages, Amount.
- **Spend by source and category** table: Source, Messages, one column per category, Total.
- **Spend by campaign** table: Campaign, Messages, Amount spent.
- **Transactions** table (server-side, paged): Date, Type, Category, Source, Recipient, Campaign / Template, Msg status, Details, Amount, Balance.
- **Export menu** (Export button dropdown): Excel (.xls), PDF (print / save), CSV.
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Apply | Reloads with the filters. | `GET /reports/transactions` / `reports.view` |
| Reset | Reloads with no filter. | `GET /reports/transactions` / `reports.view` |
| Export > Excel (.xls) | Downloads the ledger as an HTML table saved with .xls name (up to 50,000 rows). | `GET /reports/transactions/export?format=excel` / `reports.export` |
| Export > PDF (print / save) | Opens a print-ready HTML page in a new tab that calls print on load. | `GET /reports/transactions/export?format=pdf` / `reports.export` |
| Export > CSV | Downloads UTF-8 CSV with BOM. | `GET /reports/transactions/export?format=csv` / `reports.export` |
| Transactions table (server-side) | Loads rows in pages with search. | `GET /reports/transactions/data` / `reports.view` |
### Step by step
1. Open **Reports > Transactions**.
2. Set From and To. Pick a Type, Category or Country if needed. Click **Apply**.
3. Read the summary tables, then the transaction list.
4. Click **Export** and pick a format.
### Rules and limits
- Type filter: credit (Recharge), debit (Message / deduction), refund (Refund).
- Category filter: marketing, utility, authentication, service, manual.
- Country filter: a dial code of 1 to 4 digits, or "other".
- Source column: Recharge for credit rows, Manual deduction for manual debits, otherwise taken from the linked message (full rule in `WalletReportService::SOURCE_SQL`).
- Amounts show 4 decimals in the list. Balance shows 2 decimals.
- Table is paged by DataTables on the server. Export is limited to 50,000 rows (`EXPORT_LIMIT`).
- Search covers recipient name, mobile, campaign name, template name, description, reference and category.
- Export writes an activity log entry: action `export`, module `reports`, description "Exported wallet transaction report".
- Export columns: Date, Type, Category, Source, Recipient, Mobile, Campaign, Template, Msg status, Country code, Amount, Balance after, Reference, Details.
- Formula protection: cells that start with = + - @ are escaped in exports.
### If something goes wrong
- Empty list: no wallet transactions in the range, or the filters do not match.
- PDF opens but no print dialog: pop-ups are blocked. Allow pop-ups for the site.

## Reports > Deposits (wallet recharges)
> **Pre-requisites**
> - Permission `reports.view`. `reports.export` for Export.
> - Wallet recharges must exist (Razorpay or manual credit). See the Wallet screen.
**Where:** `/reports/deposits` | **Permission:** `reports.view` | **Controller:** `Reports::deposits` (table: `reports/deposits/data`, export: `Reports::depositsExport`)
Wallet top-ups (credits) with a total for the period.
### What you see on the screen
- **Filter bar:** From, To, Apply, Reset (last 30 days).
- **Deposits** table (server-side): Date, Note, Amount, Balance after.
- **Export** dropdown: Excel (.xls), PDF (print / save), CSV.
- Total deposited and count are printed as a footer row in exports.
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Apply | Reloads with from and to. | `GET /reports/deposits` / `reports.view` |
| Reset (last 30 days) | Reloads with the default range. | `GET /reports/deposits` / `reports.view` |
| Export > Excel / PDF / CSV | Downloads the deposit list with total and count. | `GET /reports/deposits/export?format=` / `reports.export` |
| Deposits table (server-side) | Loads rows in pages. Search covers the note text. | `GET /reports/deposits/data` / `reports.view` |
### Step by step
1. Open **Reports > Deposits**.
2. Set the dates and click **Apply**.
3. Use **Export** to save the list.
### Rules and limits
- Export columns: Date, Amount, Balance after, Note. Footer: "Total deposited", total amount, count of deposits.
- Export limited to 50,000 rows. The on-screen table is paged by DataTables.
- Export writes an activity log entry: action `export`, module `reports`, description "Exported wallet deposit report".
### If something goes wrong
- No rows: no recharge in the date range. Widen the dates.

## Reports > Templates (WhatsApp template results)
> **Pre-requisites**
> - Permission `reports.view`. `reports.export` for Export.
> - WhatsApp template campaigns must have sent messages in the period. Templates must be synced (see the Templates screen).
**Where:** `/reports/templates` | **Permission:** `reports.view` | **Controller:** `Reports::templates` (table: `reports/templates/data`, export: `Reports::templatesExport`)
Results per WhatsApp template for the period: campaigns, sent, delivered, read, failed and rates.
### What you see on the screen
- From, To, Apply, "This month" (reset chip).
- Totals (computed by `whatsappTemplateTotals`; exact on-screen layout not verified).
- **Results by WhatsApp template** table: Template, Category, Status, Campaigns, Sent, Delivered, Read, Failed, Delivery %, Read %. Server-side, paged.
- Export dropdown: Excel (.xls), PDF (print / save), CSV.
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Apply | Reloads with from and to. | `GET /reports/templates` / `reports.view` |
| This month | Reloads with the current month. | `GET /reports/templates` / `reports.view` |
| Export > Excel / PDF / CSV | Downloads the template results. | `GET /reports/templates/export?format=` / `reports.export` |
| Template table (server-side) | Loads rows; sortable on Sent and other numeric columns. | `GET /reports/templates/data` / `reports.view` |
### Step by step
1. Open **Reports > Templates**.
2. Set the dates. Click **Apply**.
3. Compare Delivery % and Read % across templates.
4. Use **Export** to save.
### Rules and limits
- Delivery % = Delivered / Sent. Read % = Read / Sent (template level, not the campaign level).
- Category and status are shown in capitalised form.
- Export columns: Template, Language, Category, Status, Campaigns, Sent, Delivered, Read, Failed, Delivery %, Read %.
- Export writes an activity log entry: action `export`, module `reports`, description "Exported WhatsApp template report".
### If something goes wrong
- Template missing from the list: the template was not used in a campaign in the period.

## Reports > Agents (inbox performance)
> **Pre-requisites**
> - Permission `reports.view`.
> - Inbox chats assigned to agents (`conversations.assigned_to`). Customer satisfaction ratings (CSAT) only appear after customers answer the CSAT survey.
**Where:** `/reports/agents` | **Permission:** `reports.view` | **Controller:** `Reports::agents`
Inbox performance per agent for the period.
### What you see on the screen
- From, To, Apply, "This month".
- **Inbox performance by agent** table: Agent, Conversations, Answered, Avg first response, Replies sent, Open now, CSAT (1-5) with the number of ratings in brackets.
- Footer notes: first response is the time from the first inbound message to the first non-broadcast reply (automated replies count). CSAT is credited to the agent the chat belonged to when the question was sent.
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Apply | Reloads with from and to. | `GET /reports/agents` / `reports.view` |
| This month | Reloads the current month. | `GET /reports/agents` / `reports.view` |
### Rules and limits
- Conversations are grouped by the assigned agent (`conversations.assigned_to`), because messages do not record who sent them.
- Answered = conversations with at least one reply sent (first_reply_at set).
- Avg first response = time from first inbound message to first non-broadcast reply. Automated (bot) replies count.
- Read-only. No export on this screen.
### If something goes wrong
- CSAT shows a dash: no ratings in the period.

## Reports > Click-to-WhatsApp ads (CTWA)
> **Pre-requisites**
> - Permission `reports.view`.
> - Chats must start from a Click-to-WhatsApp ad (Meta referral on the first message). Only ads clicked after this feature went live are listed.
> - For spend and cost per chat: the ad must be created in the Ads screen in live mode (`ad_campaigns` and `ad_metrics_daily`).
**Where:** `/reports/ctwa` | **Permission:** `reports.view` | **Controller:** `Reports::ctwa`
New inbox conversations that started from a Click-to-WhatsApp ad, grouped by ad (first touch).
### What you see on the screen
- From, To, Apply, "This month".
- **Conversations started from ads** table: Ad (headline), Source ID, Type, Conversations, Answered, Spend, Cost per chat, First, Last.
- Footnote: answered means at least one reply was sent. Spend and cost per chat show a dash for ads not created in Ads (live mode).
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Apply | Reloads with from and to. | `GET /reports/ctwa` / `reports.view` |
| This month | Reloads the current month. | `GET /reports/ctwa` / `reports.view` |
### Rules and limits
- Grouping key is the ad id from the referral. Headline and source link come from the first message referral.
- Spend = sum of `spend_minor` for live (`is_mock = 0`) ad campaigns. Shown as amount / 100.
- Cost per chat is computed in `ReportService::ctwaAds` (exact formula not verified here).
- Read-only. No export.
### If something goes wrong
- Ad row with dash in Spend: the ad was not created in the Ads screen, or is a test ad.

## Reports > Cart reminders (abandoned carts)
> **Pre-requisites**
> - Permission `reports.view`. `reports.export` for Export.
> - Store connection set up for WooCommerce or Shopify (`CartRecoveryService::PLATFORMS`). Cart reminders must be configured in Settings > Cart Reminders.
> - Cron `queue:process` must run so reminder messages are sent.
**Where:** `/reports/cart-reminders` | **Permission:** `reports.view` | **Controller:** `Reports::cartReminders` (export: `Reports::cartRemindersExport`)
Abandoned carts from the store and the reminder that was sent for each cart.
### What you see on the screen
- From, To, Status (All, Waiting, Reminded, Recovered, Skipped), Apply, "This month".
- Totals cards (from `totals`).
- **Abandoned carts and reminders** table: Store, Customer, Items, Total, Status, Reminders, Last reminded, Last activity.
- Export dropdown: Excel (.xls), PDF (print / save), CSV.
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Apply | Reloads with from, to and status. | `GET /reports/cart-reminders` / `reports.view` |
| This month | Reloads the current month. | `GET /reports/cart-reminders` / `reports.view` |
| Export > Excel / PDF / CSV | Downloads the cart list. | `GET /reports/cart-reminders/export?format=` / `reports.export` |
### Rules and limits
- Carts are picked by last activity inside the period.
- Status labels: open = Waiting, reminded = Reminded, recovered = Recovered, skipped = Skipped.
- Store names: WooCommerce, Shopify.
- Delivery column (export) shows Delivered to WhatsApp (sent), Delivery failed (failed), Cancelled, or Sending (pending or processing), plus the error text.
- Export columns: Store, Customer, Phone, Items, Total, Status, Reminders, Delivery / note, Last reminded, Last activity.
- Export writes an activity log entry: action `export`, module `reports`, description "Exported cart reminders report".
### If something goes wrong
- Carts stay in Waiting: check that cart reminders are set up in Settings > Cart Reminders and that cron `queue:process` runs.
- Delivery failed: the error text in the Delivery column shows the provider note.

## System > Users (team list)
> **Pre-requisites**
> - Permission `users.view` to open the list. `users.create`, `users.edit`, `users.delete` for the buttons.
> - The client must have a free user seat. The limit is the client's `max_users` set by the platform admin (`tenants` row). Empty limit means no limit.
**Where:** `/users` | **Permission:** `users.view` | **Controller:** `Users::index` (table JSON: `Users::data` at `/users/data`)
Lists the team users of this client, with role and status. Add, edit and delete users here.
### What you see on the screen
- **Header button:** Add user (only with `users.create` and a free seat).
- **Card "Team users"** with a counter on the right: "N of MAX users". Shows "limit reached" when the limit is full.
- **Users table** (server-side, sorted by Name ascending): Name (bold), Email, Phone (dash when empty), Role, Status badge, Last Login, Actions.
- **Status badge colours:** active = green, inactive = grey, blocked = red. The form only offers active and inactive.
- **Empty table text:** "No users found".
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Add user | Opens the create form. Hidden when no seat is free. | `GET /users/create` / `users.create` |
| Edit (pencil icon) | Opens the edit form for this user. | `GET /users/{id}/edit` / `users.edit` |
| Delete (trash icon) | Asks for confirmation, then soft-deletes the user. | `POST /users/{id}/delete` / `users.delete` |
| Table search | Searches name, email, phone, role name and status. | `GET /users/data` / `users.view` |
### Step by step
1. Open **System > Users**.
2. Click **Add user** to create a user, or the pencil icon to edit one.
3. Click the trash icon to delete a user and confirm the prompt.

**Task: Add a team member**
1. Click **Add user**.
2. Fill **Name**, **Email**, **Phone** (optional), pick a **Role**, enter **Password** and **Confirm password**, pick **Status**.
3. Click **Save**. The user appears in the list. The account is saved as email-verified at creation.

**Task: Reset a user password**
1. Click the pencil icon on the user.
2. Enter a new **Password** and **Confirm password**. Leave both empty to keep the current password.
3. Click **Save**. The change log shows the password as reset, not the value.
### Rules and limits
- Create and edit form fields:
- Name: required, 2 to 150 characters.
- Email: required, valid email, unique in the users table.
- Phone: optional.
- Role: required. Must exist. Super Admin cannot be chosen.
- Password (create): required, minimum 8 characters.
- Password (edit): optional. Minimum 8 characters when filled. Confirm is required when a password is filled.
- Confirm password: must match Password.
- Status: active or inactive. Empty means active.
- Super Admin role is never offered on create. On edit it is offered only to a user who already has that role.
- Only a super admin can change or delete a super-admin account. Others get: "Only a super admin can change a super-admin account."
- Seat limit: when active users reach the client's `max_users`, Add user and create are blocked with "User limit reached (X of Y). Ask the platform admin to raise this client's user limit." The count ignores soft-deleted users.
- A user cannot delete their own account: "You cannot delete your own account." (HTTP 422 for AJAX).
- Delete is a soft delete (`deleted_at` is set). The row stays in the database. The button says Delete, not Deactivate. Status is not changed by delete.
- The data JSON never returns password or token columns.
- Email uniqueness check uses the users table directly. Soft-deleted users may still block reuse of their email (not tested).
- Double-submit protection: not verified in code.
- Activity log entries (module `users`):
- create: "User created" (metadata: user_id).
- update: "User updated: <name>" with a changes list (field, old, new). Password is recorded as "password reset" only.
- delete: "User deleted" (metadata: user_id).
- All users are in the current client database (tenant).
### If something goes wrong
- "User limit reached (X of Y)...": the client has used all user seats. Ask the platform admin to raise the limit.
- "Selected role was not found.": the role no longer exists. Pick another role.
- "Super Admin cannot be assigned from this screen.": choose a different role.
- "Only a super admin can change a super-admin account.": ask a super admin.
- "You cannot delete your own account.": use another admin account.
- "Permission denied.": the user lacks the `users.*` permission for that action.

## System > Users > Create user and Edit user
> **Pre-requisites**
> - Permission `users.create` (create) or `users.edit` (edit).
> - At least one role must exist (roles are managed on the Roles screen).
**Where:** `/users/create` and `/users/{id}/edit` | **Permission:** `users.create` / `users.edit` | **Controller:** `Users::create`, `Users::store`, `Users::edit`, `Users::update`
Form to create a new team user or change an existing one.
### What you see on the screen
- Back button (returns to the Users list).
- Fields: Name (required), Email (required), Phone, Role (required dropdown, "Select role..." first), Password (required on create), Confirm password, Status (active or inactive).
- Buttons: Save and Cancel.
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Back | Returns to the user list. | `GET /users` / `users.view` |
| Save (create) | Creates the user. | `POST /users` / `users.create` |
| Save (edit) | Updates the user. Password changes only when filled. | `POST /users/{id}` / `users.edit` |
| Cancel | Returns to the user list without saving. | `GET /users` |
### Step by step
1. Fill the required fields.
2. Choose the role and status.
3. Click **Save**. On error the form keeps your values and shows the message.
### Rules and limits
- Same rules as the Users list (see above).
- Edit: when Name, Email, Phone, Role or Status change, the change is logged field by field.
- Edit: the email uniqueness check ignores the same user's own row.
### If something goes wrong
- Validation messages appear on the form (CodeIgniter validation text, for example the email must be a valid address).
- "User not found.": the id does not exist or was deleted.

## System > Roles and Permissions
> **Pre-requisites**
> - Permission `roles.view` to open the page. `roles.edit` to save the matrix. `roles.create` to add a role. `roles.delete` to delete a role.
> - The roles limit (`max_roles` on the client) applies to new roles.
**Where:** `/roles` | **Permission:** `roles.view` | **Controller:** `Roles::index` (save: `Roles::update`)
Create roles and tick the permissions each role has. The matrix is saved for all roles together.
### What you see on the screen
- **Header:** a counter of roles used against the platform limit (when `roles.create` is set), **Create role** button (opens a modal), **Save permissions** button (saves the form, only with `roles.edit`).
- **Roles list** (left column): one tab per role, with a counter "enabled/total" for each role.
- **Role panel** (right side) for the selected role: name, slug in code style, description. **Delete role** button (red, with confirmation, only with `roles.delete`, and not for the `admin` role).
- **Search permissions...** box: filters the permission rows by name or slug.
- **Summary:** "N of TOTAL permissions enabled" (live).
- **Select all** and **Clear all** buttons for the selected role.
- **Permission groups:** one block per module. Each block has a **Toggle all** link (only with `roles.edit`) and one switch per permission, with the permission name and slug.
- **Empty state:** "No roles yet. Create your first role to start assigning permissions."
- The Super Admin role is never shown on this page.
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Create role (header) | Opens the Create role modal. | Modal / `roles.create` |
| Create role (modal) | Creates the role with name, slug and description. | `POST /roles` / `roles.create` |
| Save permissions | Saves the permission switches of all roles. | `POST /roles/update` / `roles.edit` |
| Role tab (left list) | Shows that role's panel. | Client-side only |
| Select all | Ticks every switch in this role's panel. Not saved until Save permissions. | Client-side / `roles.edit` |
| Clear all | Unticks every switch in this role's panel. Not saved until Save permissions. | Client-side / `roles.edit` |
| Toggle all (per module) | Ticks or unticks all switches in one module. | Client-side / `roles.edit` |
| Search permissions | Filters rows by name or slug. | Client-side / `roles.view` |
| Delete role | Confirms, then deletes the role and its permission links. | `POST /roles/{id}/delete` / `roles.delete` |
| Switch (per permission) | Turns one permission on or off for the role. Saved with Save permissions. | `POST /roles/update` / `roles.edit` |
### Step by step
1. Open **System > Roles & Permissions**.
2. Pick a role tab on the left.
3. Tick or untick the permissions. Use search, module toggles or Select all / Clear all.
4. Click **Save permissions**.

**Task: Create a custom role**
1. Click **Create role**.
2. Enter **Name** (2 to 100 characters), **Slug** (letters, numbers, `-` and `_`, up to 100 characters, for example `agent`), and an optional **Description** (up to 255 characters).
3. Click **Create role**. Then tick its permissions and click **Save permissions**.
### Rules and limits
- Roles are listed by name. The `super-admin` and `super_admin` roles are hidden from the page and the matrix never changes them.
- Save: for each role in the form, its permissions are replaced with the ticked list. A role with no ticks is cleared.
- Create role: slug must be unique, 2 to 100 characters, letters, numbers, `_` and `-` only. Slugs `super-admin` and `super_admin` are reserved.
- Create role is blocked when the roles limit is reached: "Role limit reached (X of Y). A platform admin can raise it on the client page."
- Delete role is blocked for the super-admin, super_admin and admin slugs: "System roles cannot be deleted."
- Delete role is blocked when users still have the role: "Cannot delete a role assigned to users." The role's permission links are removed with the role.
- Activity log entries (module `roles`): "Permissions matrix updated" (update), "Role created" (create, with role_id), "Role deleted" (delete, with role_id).
- Built-in roles from the seeder: super-admin and admin (all permissions), manager and agent (lists below). Seeder re-sync only touches built-in roles. Custom roles keep their grants.
- Super Admin always passes every permission check (`can()` returns true for that role).

### Permission groups and slugs (seeded list)
The seeder creates 59 permissions. Module group, then slug (name).

| Module | Slug (name) |
|---|---|
| dashboard | `dashboard.view` (View Dashboard) |
| contacts | `contacts.view` (View Contacts), `contacts.create` (Create Contacts), `contacts.edit` (Edit Contacts), `contacts.delete` (Delete Contacts), `contacts.import` (Import Contacts), `contacts.export` (Export Contacts) |
| campaigns | `campaigns.view` (View Campaigns), `campaigns.create` (Create Campaigns), `campaigns.edit` (Edit Campaigns), `campaigns.delete` (Delete Campaigns), `campaigns.start` (Start Campaigns) |
| emails | `emails.view` (View Emails), `emails.send` (Send Emails), `emails.delete` (Delete Emails) |
| ai | `ai.use` (Use AI Copilot) |
| templates | `templates.view` (View Templates), `templates.create` (Create Templates), `templates.edit` (Edit Templates), `templates.delete` (Delete Templates), `templates.sync` (Sync Templates) |
| chat | `chat.view` (View Chat), `chat.send` (Send Messages), `chat.assign` (Assign Conversations), `chat.close` (Close Conversations) |
| automations | `automations.view`, `automations.create`, `automations.edit`, `automations.delete` |
| sequences | `sequences.view`, `sequences.create`, `sequences.edit`, `sequences.delete` |
| keywords | `keywords.view`, `keywords.create`, `keywords.edit`, `keywords.delete` |
| reports | `reports.view` (View Reports), `reports.export` (Export Reports) |
| guide | `guide.view` (View Guides) |
| settings | `settings.view` (View Settings), `settings.edit` (Edit Settings) |
| users | `users.view` (View Users), `users.create` (Create Users), `users.edit` (Edit Users), `users.delete` (Delete Users) |
| roles | `roles.view` (View Roles), `roles.create` (Create Roles), `roles.edit` (Edit Roles), `roles.delete` (Delete Roles) |
| queue | `queue.view` (View Queue), `queue.manage` (Manage Queue) |
| social | `social.view` (View Social), `social.create` (Create Social Posts), `social.accounts` (Manage Social Accounts) |
| ads | `ads.view` (View Ads), `ads.create` (Create Ads), `ads.activate` (Launch Ads), `ads.accounts` (Manage Ad Settings) |

Notes:
- `can('*')` is true for a session that holds the `*` permission. `*` is not a seeded row.
- Some screens use slugs that are not in the seeded list. Check the screen's own **Permission** line.

### Default grants (seeder)
- **manager:** dashboard.view; all contacts, campaigns, emails (view, send, delete), ai.use, all templates, all chat, all automations, sequences and keywords; reports.view, reports.export; guide.view; settings.view; queue.view, queue.manage; social.view, social.create; ads.view, ads.create.
- **agent:** dashboard.view; contacts.view; campaigns.view; emails.view; chat.view, chat.send, chat.close; templates.view; automations.view; sequences.view; keywords.view; reports.view; guide.view; social.view.
- Added later by `PermissionDefaults`: `emails.delete` and `ai.use` are granted to admin and manager when first seen. Later revocations are kept.

### If something goes wrong
- "Invalid permissions payload.": the form did not send the permission list. Reload and try again.
- "Permission denied.": the user lacks `roles.edit`.
- Roles page says "No roles yet": create a role first.
- A saved change does not apply to a logged-in user: the permission list is stored in the session at login. Ask the user to log out and in again (the refresh rule is not verified in code).

## System > Activity Logs
> **Pre-requisites**
> - Permission `reports.view`, `settings.view` or `users.view` (any one). Export needs the same permission.
> - Logs are written by actions in the app. Old rows are removed by the daily prune or `logs:cleanup`.
**Where:** `/activity-logs` | **Permission:** `reports.view` or `settings.view` or `users.view` | **Controller:** `ActivityLogs::index` (table JSON: `ActivityLogs::data`, export: `ActivityLogs::export`)
Audit trail of user actions in this client: who did what, when, from which IP, and what changed.
### What you see on the screen
- **Header:** **Export CSV** button (the link carries the current filters).
- **Filter bar:** Search Keywords (text), Module (All Modules plus each module in the logs), User (All Users), From Date, To Date, Reset button.
- **Table:** Date & Time, User, Module, Action (coloured badge), Description & Changes, IP Address, Details.
- **Details button** on each row: opens a modal with three tabs: Changes (table of Field, Previous / Old Value, Updated / New Value), Context (description, IP, user agent, parameters) and Raw (JSON of the metadata, with a copy button).
- The Details button is coloured when the row has changes.
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Export CSV | Downloads the filtered log (up to 5,000 rows) as CSV with a UTF-8 BOM. Writes its own log entry. | `GET /activity-logs/export` / `reports.view` or `settings.view` or `users.view` |
| Search Keywords | Matches description, action and module (server-side). The table search also covers user name and email. | `GET /activity-logs/data?q=` / same |
| Module | Filters by module. | `GET /activity-logs/data?module=` / same |
| User | Filters by user id. Non-admins see only their own rows, so the list shows only their name. | `GET /activity-logs/data?user_id=` / same |
| From Date / To Date | Filters created date (whole days, inclusive). | `GET /activity-logs/data?date_from=&date_to=` / same |
| Reset | Clears the five filter fields and reloads the table. | Client-side |
| Details | Opens the event modal (Changes, Context, Raw). | Client-side / same |
### Step by step
1. Open **System > Activity Logs**.
2. Type a word in **Search Keywords**, or pick a Module, User and date range.
3. Click **Details** on a row to see what changed.
4. Click **Export CSV** to save the filtered rows.
### Rules and limits
- Viewer scope:
- Admin roles (`super-admin`, `super_admin`, `admin`) and users with `*` see all users' rows.
- Everyone else sees only their own rows.
- Rows from platform-admin actions (impersonation, or metadata `by_platform_admin`) are hidden from client users.
- Default sort: newest first (Date & Time descending).
- The action filter is accepted in the URL (`action` parameter) but the page has no control for it.
- Export CSV: max 5,000 rows. Columns: ID, Date/Time (UTC), User (or "System"), Email, Action, Module, Description, IP Address, Metadata (JSON). Spreadsheet formula characters are neutralised.
- Export writes an activity log entry: action `export`, module `activity_logs`, description "Exported activity logs to CSV (N rows)".
- Retention: 30 days (`ActivityLogModel::RETENTION_DAYS`). The prune runs once per day on the first logged action (cache key per tenant). `php spark logs:cleanup [days]` deletes rows older than the given days (default 30).
- `log_activity()` stores action, module, description, user id, IP address, user agent, metadata (JSON) and created_at. IP and user agent are taken from web requests only.
- A failed log write never breaks the action being logged.
- Action verbs used in the app: create, update, delete, send, run, dispatch, schedule, pause, resume, cancel, toggle, import, export, login, logout.
- Examples of logged modules: users (create, update, delete), roles (create, update, delete), reports (export), campaigns (retarget create), activity_logs (export). Other modules write their own entries (see each screen).

### If something goes wrong
- No rows: check the filters, or that the event is in the last 30 days.
- A non-admin sees only their own rows: this is by design. Ask an admin for the full history.
- Export CSV returns only 5,000 rows: narrow the dates and export again.
- "Permission denied." on open: the user has none of `reports.view`, `settings.view`, `users.view`.

## Wallet > WhatsApp wallet
> **Pre-requisites**
> - Permission `settings.view` to open the page. `settings.edit` to add money (Add money form).
> - The client must use Meta Cloud API as the WhatsApp provider. The wallet chip in the top bar and the wallet charge are only active for Meta providers (`is_meta_provider()`).
> - The platform admin must turn the wallet on for this client and set the balance (Platform > client > Wallet). Without that the balance shows "Wallet off" and sending is paused.
> - Online recharge needs online payments set up by the platform admin (Razorpay or Mswipe, both on the platform side), and a wallet currency that the gateway supports (INR for Razorpay and Mswipe).
> - Cron `wallet:settle` (daily) refunds charges for messages that were never delivered. Cron `payments:reconcile` (every 10 minutes) credits Mswipe links that were paid but not returned.
**Where:** `/wallet` | **Permission:** `settings.view` | **Controller:** `Wallet::index` (ledger JSON: `Wallet::transactionsData` at `/wallet/transactions`; invoices JSON: `Wallet::paymentsData` at `/wallet/payments`)
The client's view of the WhatsApp wallet: balance, status, spending limits, online recharge, the ledger and online recharge invoices. The full ledger with filters is in Reports > Transactions.
### What you see on the screen
- **Banner (red):** "Your WhatsApp wallet is empty. Messages and campaigns are blocked until your platform admin adds money." Shown when the wallet is on and the balance is 0 or below.
- **Banner (amber):** "Your WhatsApp wallet balance is low." with the low-balance threshold. Shown when the balance is below the low-balance alert.
- **Pending payment notices:** one card per Mswipe payment started in the last 6 hours that is not complete yet. Shows the amount and start time, with **Check now** and **Dismiss** buttons.
- **Balance card ("Available balance"):** the balance in the wallet currency symbol. Badge "Wallet" (green, on) or "Wallet off" (grey, with the text "Sending is paused until the wallet is turned on.").
- **Balance card facts:** Low-balance alert (only if set), GST on charges (only if the GST % is above 0), Free service replies: used / limit this month (limit 1,000).
- **Add money card:** quick amount chips (500, 1,000, 2,000, 5,000, 10,000 - only those inside the allowed min and max), Amount field, "Pay with" radio buttons (only when two gateways are on), a summary line with GST, and **Pay securely**. Without the `settings.edit` permission the card says "You can view the wallet, but adding money needs the settings permission." If online payment is not usable, the card shows the reason instead of the form.
- **Spending limits card** (only if a daily or monthly cap is set): progress bars "Today" and "This month" with spent / cap. Bar colour: green below 80%, amber 80% to 99%, red at 100%.
- **How WhatsApp billing works card:** text on billing (per delivered message, by category and country; free-form replies free for the first 1,000 each month; failed and unbilled messages refunded).
- **Latest transactions card:** Type filter (All types, Recharge, Message / deduction, Refund), search box ("Search note or amount"), and the ledger table: Date, Type (coloured badge), Details, Amount (+ green for money in, - red for money out), Balance. Server-side paging and sorting. Link "Full report" goes to Reports > Transactions.
- **Online recharges and invoices card:** search box ("Search invoice or amount") and table: Date, Invoice, Added to wallet, GST, Paid. Server-side paging and sorting. Each row has an invoice link (opens the invoice with print on load).
- Top-bar wallet chip is described in the Top bar section.
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Transaction report (header) | Opens the wallet transaction report. | `GET /reports/transactions` / `reports.view` |
| Check now (pending notice) | Opens the Mswipe return page, which asks Mswipe for the payment status and credits it if paid. | `GET /wallet/recharge/return?order=` / `settings.view` |
| Dismiss (pending notice) | Hides the notice in this browser only (stored in localStorage). The payment is still checked in the background. | Client-side |
| Quick amount chip | Fills the Amount field. | Client-side |
| Pay securely | Starts the online payment (Razorpay checkout or Mswipe redirect). | `POST /wallet/recharge/order` then `POST /wallet/recharge/verify` (Razorpay) / `settings.edit` |
| Type filter (ledger) | Filters the ledger by type. | `GET /wallet/transactions?type=` / `settings.view` |
| Ledger search | Searches the ledger note (description) and amount. | `GET /wallet/transactions` / `settings.view` |
| Invoice link (per recharge row) | Opens the printable invoice. | `GET /wallet/invoice/{id}?print=1` / `settings.view` |
| Full report | Opens Reports > Transactions. | `GET /reports/transactions` / `reports.view` |
### Step by step
1. Open **Wallet** from the menu or the top-bar wallet chip.
2. Read the balance, status and banners.
3. Check the **Latest transactions** list to see what was charged or refunded.
4. To add money, see the Add money section below.

**Task: Filter the ledger to recharges only**
1. In **Latest transactions**, set the Type filter to **Recharge**.
2. Use the search box to find a note or amount.

**Task: Check a payment that was not credited**
1. Find the pending notice and click **Check now**.
2. The page asks the gateway. The result shows as a success, info or error message.
### Rules and limits
- Wallet status (`health` state):
- `off`: wallet is turned off for this client. Sending is paused.
- `empty`: wallet is on and the balance is 0 or below.
- `low`: wallet is on and the balance is below the low-balance alert (only when the alert is above 0).
- `ok`: wallet is on and the balance is fine.
- Price of one message (server side): Meta rate for the receiver's country and category, plus the platform markup %, plus the GST %. The client sees only the final price. Markup is not shown on this page. GST is shown only when above 0.
- Free service replies: the first 1,000 free-form service replies each calendar month are charged 0 and logged as a debit with note "Free service message". After that the service category is charged.
- Sending is refused when the wallet is off (HTTP 402, "The WhatsApp wallet is off, so sending is paused. Incoming messages still arrive. Ask your platform admin to turn the wallet on.").
- Sending is refused when the spending limit is reached (HTTP 402, "Spending limit reached. The daily or monthly WhatsApp spending limit has been used. Ask your platform admin to raise it."). Daily cap counts from midnight, monthly cap from the 1st of the month. A cap of 0 means no limit.
- Sending is refused on insufficient balance (HTTP 402, "Insufficient wallet balance. Recharge your wallet to keep sending."). The balance update is atomic, so it never goes below zero.
- Refunds: a failed message or an undelivered message is refunded. Undelivered charges older than 30 days are refunded by `wallet:settle`. Refund rows show type Refund (with the same base and tax amounts).
- Amount decimals on this page use the app money format (exact decimals not verified here).
- Wallet currency follows the client's country. The top-bar layout runs this check on each page load when the chip is shown (`alignCurrencyToCountry`).
- The wallet settings (markup %, GST %, low-balance alert, limits, on or off) are set only by the platform admin. The client cannot change them here.
- Read-only ledger: no edit or delete on this page.
- Tenant: all data is in the current client database.
- Activity log: the page itself writes no entry. Each charge and refund is a row in the ledger.

### If something goes wrong
- "Your WhatsApp wallet is empty": ask the platform admin to add money. The admin can also enable an online payment link (see Add money).
- "Wallet off" with the text "Sending is paused...": the platform admin must turn the wallet on.
- Campaign sends fail with "Spending limit reached...": the daily or monthly cap is used. Ask the platform admin to raise the limit.
- Campaign sends fail with "Insufficient wallet balance...": add money.
- Pending notice does not go away after payment: click **Check now**. If the money is still not credited after a few minutes, contact the platform admin.
- Dismissed notice came back on another browser: dismiss is per browser (localStorage), by design.

## Wallet > Add money (online recharge)
> **Pre-requisites**
> - Permission `settings.edit` to pay. Without it the Add money card is read-only.
> - Online payment set up by the platform admin: Razorpay (key id, key secret, webhook secret, enabled) and/or Mswipe (environment, customer code, user id, client id, password, fallback mobile). Razorpay and Mswipe settings are on the platform side only.
> - Wallet currency must be INR. Other currencies see "Online payment is available for INR ... wallets only. Ask your platform admin to add money."
> - The client must have a 10-digit mobile number on the user (for Mswipe) or the platform fallback mobile set.
**Where:** `/wallet` (Add money card) | **Permission:** `settings.edit` for payment, `settings.view` for the page | **Controllers:** `Wallet::rechargeOrder` (`POST /wallet/recharge/order`), `Wallet::rechargeVerify` (`POST /wallet/recharge/verify`), `Wallet::rechargeReturn` (`GET /wallet/recharge/return`)
Adds money to the WhatsApp wallet by online payment. The wallet is credited with the amount typed. GST is added on top at payment and is shown on the invoice.
### What you see on the screen
- Quick amount chips inside the allowed range.
- Amount field (whole numbers). Hint: "Between [min] and [max]." Defaults: min 100 and max 100,000 (platform settings).
- "Pay with" options when both gateways are on: Razorpay (UPI, cards, netbanking) and Mswipe (pay by link).
- Summary line:
- With GST: "You pay X (A + G GST). A will be added to your wallet."
- Without GST: "No GST is added."
- Pay securely button (shows a spinner while busy).
- Alert line under the form for errors and states (kept on screen and also shown as a toast).
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Quick amount chip | Sets the Amount field. | Client-side |
| Pay with (radio) | Picks the gateway. | Client-side |
| Pay securely (Razorpay) | Creates an order, opens Razorpay checkout, then verifies the payment and credits the wallet. | `POST /wallet/recharge/order` (gateway razorpay), then `POST /wallet/recharge/verify` / `settings.edit` |
| Pay securely (Mswipe) | Creates a Mswipe payment link and redirects the browser to Mswipe. | `POST /wallet/recharge/order` (gateway mswipe) / `settings.edit` |
| Check now (after returning from Mswipe) | Checks the payment with Mswipe and shows the result. | `GET /wallet/recharge/return?order=` / `settings.view` |
### Step by step
**Task: Add money with Razorpay**
1. Open **Wallet**. Enter the amount or click a chip. The summary shows the total with GST.
2. Choose Razorpay (only if you see both options).
3. Click **Pay securely**. The Razorpay checkout opens.
4. Pay in the checkout. The page verifies the payment and shows the result. The balance updates.
5. If the browser closes after paying, the Razorpay webhook still credits the wallet. Check the balance later.

**Task: Add money with Mswipe**
1. Enter the amount and choose Mswipe.
2. Click **Pay securely**. The browser goes to the Mswipe page.
3. Pay on Mswipe. Mswipe returns you to the Wallet return page, which checks the payment and shows the result.
4. If you did not come back, the pending notice on the Wallet page keeps the link until it is checked (**Check now**). A background job also checks open links.
### Rules and limits
- Amount: must be a number between the client's minimum and maximum (defaults 100 and 100,000). Outside that: "Enter an amount between X and Y."
- Razorpay only for INR wallets. Mswipe only for its supported currency (INR).
- Razorpay order: GST = amount x GST % / 100, rounded to 2 decimals (paise). The browser summary and the server use the same figure. Amount is sent to Razorpay in paise.
- Mswipe link: needs a 10-digit mobile. The paying user's own mobile is used first, then the platform fallback. Without one: "A 10 digit mobile number is needed for the payment link. Ask your platform admin to set one in the payment settings."
- Payment is credited only after the signature is verified (Razorpay) or Mswipe confirms the payment status with amount and order id matching (Mswipe). The return page never credits by itself, it asks Mswipe.
- Each payment is credited once (idempotent on the gateway payment id). A repeat is answered with "Payment already credited."
- Mismatch of amount: refused (Mswipe: "Paid amount does not match the order.").
- Razorpay webhook credits even if the browser closes. Mswipe back-post is only a trigger to re-check, and `payments:reconcile` (every 10 minutes) credits Mswipe links paid but not returned.
- Every successful recharge creates a paid row with an invoice number (format `INV-<TENANT>-<YYYYMM>-<5-digit id>`), listed under Online recharges and invoices.
- Pending Mswipe links shown in the notices are those created in the last 6 hours. Open links from the last 3 days are checked each time the Wallet page opens (up to 5 at a time).
- Razorpay messages:
- Checkout closed by the user: "Payment cancelled." "You were not charged."
- Checkout error: "Payment failed." followed by the gateway description. "You were not charged. Try again or use another payment method."
- Verification failed: "Payment could not be verified. If money was deducted it will be credited automatically within a few minutes, or contact support." (HTTP 400, or 500 on an unexpected error with the "We could not confirm your payment yet" text.)
- Gateway busy or unreachable: "Could not reach the payment gateway. Please try again in a moment." or "The payment gateway is busy. Please try again in a minute."
- Keys rejected: "Online payment is not set up correctly. Please contact your platform admin."
- Mswipe messages: "Payment is still pending..." (info), "The payment failed. You were not charged." (error), "Could not check the payment." (error), "Payment already credited." (success).
- A verified payment is credited to the wallet ledger as a credit (Recharge) row. Whether an activity-log entry is also written was not verified.
- The GST % and recharge limits come from the platform admin settings. The client cannot change them.

### If something goes wrong
- Add money card says "Online payment is not set up yet." Ask the platform admin to enable online payments.
- Add money card says "... wallets only": the wallet currency is not supported by the gateway.
- "Could not start the payment. Please try again.": server error. Try again. If it repeats, contact the platform admin.
- Money deducted but balance not updated: wait a few minutes. The webhook or reconcile job credits it. Check **Online recharges and invoices**.
- Razorpay checkout did not open: the checkout script did not load (check the browser console and the network).

## Wallet > Invoice (online recharge)
> **Pre-requisites**
> - Permission `settings.view`.
> - A paid online recharge must exist. Unpaid rows show "Invoice not found."
**Where:** `/wallet/invoice/{id}` (add `?print=1` to print on open) | **Permission:** `settings.view` | **Controller:** `Wallet::invoice`
Printable invoice for one online wallet recharge. Use the browser's Save as PDF.
### What you see on the screen
- **Print / Save as PDF** button (hidden in print view).
- Seller block: company name, address and GSTIN from the platform invoice settings.
- Client name (the app name of this client).
- Invoice number, date, credit (added to wallet), GST and total paid.
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Print / Save as PDF | Opens the browser print dialog. | Client-side |
| Invoice link (Online recharges and invoices table) | Opens the invoice with print on load. | `GET /wallet/invoice/{id}?print=1` / `settings.view` |
### Rules and limits
- Only rows with status paid are shown. Other IDs return HTTP 404 "Invoice not found."
- Seller details come from the platform invoice company, address and GSTIN settings.
- Read-only.

### If something goes wrong
- "Invoice not found.": the row is not paid, or the ID is wrong.
- Print dialog does not open: pop-up or print blocked by the browser. Use the Print / Save as PDF button.

## Settings > Who can open Settings (overview)
> **Pre-requisites**
> - A user with `settings.view` to read. `settings.edit` to save or run actions.
> - Settings belong to the platform admin. A client user never sees the main Settings screen, whatever role they have (code rule in `Settings::guardSettings`).
> - To manage a client's settings, the platform admin opens **Platform > Clients > [client] > Settings** (`/platform/clients/{key}/settings`). An admin who is impersonating a client also gets the main screen.
**Where:** `/settings` (client: redirects to the dashboard with "Settings are managed by your platform administrator.") | **Permission:** `settings.view` | **Controller:** `Settings::index` (platform: `PlatformClients::clientSettings`)
One long settings screen with eleven tabs. The platform admin edits every tab for one client. Client users keep only Email Settings and the Connect WhatsApp action.
### What you see on the screen
- Left tab list (11 tabs): Provider, Go Live, App, Email, Webhooks, ElintOm POS, AI, Business Hours, Payments, Cart Reminders, API Keys.
- Header button: **Save settings** (submits the whole form in one request).
- The top of the page loads with the current values. Secrets are masked. Leave a masked field as it is to keep the stored value.
### Buttons and actions (screen level)
| Control | What it does | Route / permission |
|---|---|---|
| Tab buttons | Switch between the 11 tabs. Deep links like `/settings#tabWebhooks` open a tab. | Client-side |
| Save settings | Saves all tabs (form section `all`). | `POST /settings/save` / `settings.edit` |
| Settings link in profile menu: Connect WhatsApp | Runs Embedded Signup for the client. Allowed for client users with `settings.edit`. | `POST /settings/embedded-signup` / `settings.edit` (client allowed) |
| Email Settings page | Client page for sending domains, senders and bounce tracking. | `GET /settings/email` / `settings.view` (client allowed) |
### Rules and limits
- Client users: `GET /settings` redirects to the dashboard. Any other main-settings action returns "Settings are managed by your platform administrator." (HTTP 403 for AJAX).
- Only two actions are open to client users: Email Settings page (`settings.view`) and Connect WhatsApp (`settings.edit`). The email page also lets a client save the business postal address (section `email_compliance`).
- Secrets (API keys, secrets, passwords, tokens, PINs) are stored encrypted and shown masked. A blank or masked value does not overwrite the stored value.
- Save runs per section (the form sends `section`). A section with an invalid value stops that section and shows its message.
- Some saves write an activity log entry (module `settings`): Facebook lead login config, AI voice agent settings, customer payment (Razorpay) keys. Other saves: not verified.
- Tenant: every value is stored in the current client database through the settings service. Platform defaults come from the master database.
- The screen docs file `docs/SETTINGS.md` describes an older tab layout (Cheerio API, Go Live, App, SMTP, Webhooks). Use the tab list above.
### If something goes wrong
- The Settings menu item sends you to the dashboard: you are a client user. Ask your platform admin.
- "Permission denied.": the user has no `settings.view` or `settings.edit` for that action.
- A save shows a red message: read the message, fix the field, and save again. Messages are listed under each tab below.

## Settings > Provider (WhatsApp provider and Team Inbox channels)
> **Pre-requisites**
> - `settings.view` to see. `settings.edit` to save or test.
> - For External Direct API: an External (Cheerio) API key from the External dashboard.
> - For Meta Cloud API: a Meta app, a Phone Number ID and a permanent access token (manual) or Embedded Signup.
> - Instagram and Messenger need a Meta Page access token and a Facebook Page ID.
**Where:** `/settings` (tab Provider) | **Permission:** `settings.view` / `settings.edit` | **Controllers:** `Settings::save` (section `provider`, `cheerio`, `meta`, `all`), `Settings::testCheerio`, `Settings::testMeta`, `Settings::testPageMessaging`, `Settings::embeddedSignup`
Chooses the WhatsApp provider for the client and stores its credentials. Only one WhatsApp provider is active at a time.
### What you see on the screen
- **Provider switch** (two cards): External Direct API (x-api-key, contact and workflow sync) and Meta Cloud API (Bearer token, Phone Number ID, official Graph webhooks). The selected card shows the active state.
- **External credentials** (External Direct API):
- API Key (masked, show/hide eye button). Link "Open API keys" to the External dashboard.
- External / Elintom WhatsApp number (digits, used for display).
- Webhook Verify Token (masked).
- Webhook Secret (masked).
- API endpoint (read-only display of the base URL).
- Setup path card with "Create API key" link.
- **Test connection** button (`btnTestCheerio`).
- **Meta app (for Embedded Signup)** (hidden when the platform Tech Provider is configured for the client):
- Meta App ID, Embedded Signup Config ID, App Secret (masked, used as webhook secret), Two-step PIN (6 digits, masked).
- Link "Open Meta Apps".
- **Manual credentials (optional)**: Permanent Access Token (masked), Phone Number ID, WABA ID, Graph API Version (default `v25.0`), Webhook Verify Token (masked), Graph Base URL (read-only).
- **Team Inbox channels (Instagram / Messenger)**: Lead Login Config ID (numeric), Facebook Page ID, Instagram Account ID (optional), Page Access Token (masked), switch **Enable Instagram Inbox**, switch **Enable Messenger Inbox**, **Test Page Messaging** button (`btnTestPageMessaging`).
- **Test connection** button for Meta (`btnTestMeta`).
- The Facebook Lead Ads note: the same Page token receives Lead Ads for workflows.
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Provider card (External / Meta) | Saves the chosen provider right away (section `provider`). | `POST /settings/save` (section=provider) / `settings.edit` |
| Test connection (External) | Calls the External API with the saved key and shows the result. | `POST /settings/test-cheerio` / `settings.view` |
| Test connection (Meta) | Calls the Meta Graph API with the saved token and shows the result and checklist. | `POST /settings/test-meta` / `settings.view` |
| Test Page Messaging | Tests the Instagram and Messenger page token. | `POST /settings/test-page-messaging` / `settings.view` |
| Connect WhatsApp (Embedded Signup, profile menu) | Starts Meta Embedded Signup with the auth code and saves the Meta connection. | `POST /settings/embedded-signup` / `settings.edit` (client allowed) |
| Show / hide eye buttons | Shows or hides a masked secret in the page. | Client-side |
| Save settings | Saves every field of this tab with the rest of the form. | `POST /settings/save` (section=all) / `settings.edit` |
### Step by step
**Task: Connect External Direct API**
1. Create an API key in the External dashboard (link on the tab).
2. Paste it into **API Key**. Enter the **External / Elintom WhatsApp number**.
3. Enter a long random **Webhook Verify Token** and, if used, **Webhook Secret**. Use the same values in the External webhook settings.
4. Click **Test connection**. Fix the message if it fails.
5. Click **Save settings**.

**Task: Connect Meta Cloud API (manual)**
1. Select **Meta Cloud API**.
2. Enter **Phone Number ID**, **WABA ID**, **Permanent Access Token**, and optionally Graph API Version.
3. Enter **App Secret** and the webhook verify token. Enter **Two-step PIN** (6 digits) if the number uses one.
4. Click **Test connection**. The checklist shows the result.
5. Click **Save settings**.

**Task: Turn on Instagram and Messenger in Team Inbox**
1. Enter **Facebook Page ID**, **Page Access Token**, and optionally **Instagram Account ID**.
2. Switch on **Enable Instagram Inbox** and/or **Enable Messenger Inbox**.
3. Click **Test Page Messaging**, then **Save settings**.
### Rules and limits
- Provider values allowed: `cheerio` (External) or `meta`. Anything else: "Choose External or Meta." (HTTP 422).
- Two-step PIN: must be exactly 6 digits, else "Meta two-step PIN must be exactly 6 digits."
- Lead Login Config ID: empty or 5 to 32 digits, else "Lead Login Config ID must be the numeric Facebook configuration ID."
- Lead Login Config changes are logged: action `update`, module `settings`, "Updated Facebook lead login configuration".
- An empty Graph API Version is saved as the current one (`v26.0`, `Config\MetaGraph`); a saved version older than `v22.0` is not used.
- Inbox channel switches save as `1` or `0`.
- Provider credentials are read from settings, never from `.env` or client input.
- Embedded Signup needs an auth code from Meta. Without one: "Missing Embedded Signup auth code." (HTTP 422). Meta errors are mapped to a readable message (HTTP 502).
- Test buttons never save values by themselves. Save is still needed.
- Meta and External tests send no customer message.
### If something goes wrong
- Test connection fails with invalid key or token: copy the value again from the provider dashboard. Check for spaces.
- "Missing Embedded Signup auth code.": start Connect WhatsApp again.
- Two-step PIN error: enter exactly 6 digits.
- Instagram or Messenger does not receive messages: check the Page ID, the Page token and that the Page webhook is subscribed (see the Webhooks tab).

## Settings > Go Live
> **Pre-requisites**
> - `settings.view`. The active provider must have saved credentials (Provider tab).
**Where:** `/settings` (tab Go Live) | **Permission:** `settings.view` | **Controllers:** `Settings::testMeta` or `Settings::testCheerio` (used by Refresh checklist)
Launch checklist. It shows whether the active provider is ready to send live messages.
### What you see on the screen
- **Go Live checklist** list (filled by Refresh checklist). Each item shows a status.
- **Details** box (`goLiveDetails`) with the raw result text. Starts with "Click Refresh checklist".
- Links: **Open Meta Business** (for Meta) or **Open External** (for External).
- Help box "Message anyone - rules": link **Templates > Create**.
- Note: WABA go-live and template approval are done in Meta Business Manager (Meta) or in the External dashboard (External).
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Refresh checklist | Runs the test for the active provider (Meta or External) and fills the checklist. | `POST /settings/test-meta` or `POST /settings/test-cheerio` / `settings.view` |
| Open Meta Business / Open External | Opens the provider dashboard in a new tab. | External link |
| Templates > Create | Opens the Create template screen. | `GET /templates/create` / `templates.create` |
### Step by step
1. Save the Provider tab first.
2. Open **Go Live** and click **Refresh checklist**.
3. Fix each item that is not ready, then refresh again.
### Rules and limits
- The checklist is read from the provider test result. It does not change any setting.
- Only the provider that is selected on the Provider tab is tested.
### If something goes wrong
- Checklist item not ready: follow the text in Details. Usually a missing token, phone number ID or template approval.

## Settings > App
> **Pre-requisites**
> - `settings.edit` to save.
**Where:** `/settings` (tab App) | **Permission:** `settings.view` / `settings.edit` | **Controller:** `Settings::save` (section `app`)
Brand, timezone, contact details and WhatsApp marketing rules (quiet hours and frequency cap).
### What you see on the screen
- **Branding:** Site Name, Tagline, Site Logo (upload) with Remove logo switch, Favicon (upload) with Remove favicon switch.
- **"Powered By" attribution:** Enable attribution switch, Brand / Provider Name, Destination Website Link, Provider Micro-Logo / Icon (upload) with Remove logo switch, Attribution Preview (link and text).
- **Application:** Timezone (searchable list, grouped), Support / App Email, App URL.
- **WhatsApp quiet hours:** "No marketing from" (time) and "Until" (time).
- **WhatsApp marketing limits:** "Max 1 marketing message per contact every" (days, 0 to 30) and the switch "Automatically ask new contacts for WhatsApp opt-in (once per contact)".
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Save settings | Saves the App tab fields. | `POST /settings/save` (section=app or all) / `settings.edit` |
| Remove logo / Remove favicon / Remove powered-by logo | Clears the stored image on save. | Same form |
### Step by step
1. Set Site Name and Tagline.
2. Upload logo and favicon if needed.
3. Pick the timezone. Enter the support email and App URL.
4. Set quiet hours and the marketing frequency cap if needed.
5. Click **Save settings**.
### Rules and limits
- Quiet hours: both start and end (HH:MM) or neither. Start and end must differ. Otherwise: "WhatsApp quiet hours need both a start and an end time (HH:MM), and they must be different. Leave both empty to turn quiet hours off."
- Marketing frequency cap: whole number from 0 to 30 days (0 = off). Otherwise: "Marketing frequency cap must be a whole number of days from 0 to 30 (0 turns the cap off)."
- Timezone is used for scheduling and displayed times.
- Uploaded logo and favicon: file size and type limits not verified in this screen.
- Attribution toggle controls the "Powered by" line shown in the app.
### If something goes wrong
- Quiet hours error: set both times, or clear both.
- Frequency cap error: enter 0 to 30.

## Settings > Email (SMTP, External email and Amazon SES)
> **Pre-requisites**
> - `settings.edit` to save. `settings.view` to see.
> - SMTP: host, port, username, password. External email: a default campaign (from the External dashboard). SES: AWS access key, secret, region and a verified From identity.
**Where:** `/settings` (tab Email) | **Permission:** `settings.view` / `settings.edit` | **Controller:** `Settings::save` (sections `email`, `smtp`, `cheerio_email`, `ses`, `sendgrid`), `Settings::testEmail`, `Settings::testSmtp`
Chooses the email provider that sends system and campaign email, and stores its credentials.
### What you see on the screen
- Three provider cards: **SMTP**, **External** (Cheerio email), **Amazon SES**. The active one is marked.
- **SMTP credentials:** SMTP Host, Port, Encryption (dropdown), Username, Password (masked), From Email, From Name.
- **External Email API:** Default campaign (dropdown of campaigns, "-- Select campaign --" first).
- **Amazon SES Credentials (API v2):** AWS Access Key ID, AWS Secret Access Key (masked), AWS Region, From Email (verified identity), From Name, Configuration Set, Max Send Rate (emails per second, 1 to 1000), SNS Topic ARN.
- **Bounce & Complaint Webhook (SNS HTTPS subscription):** read-only URL with **Copy** button (`btnCopySesWebhook`).
- **Test Email Provider** button (`btnTestEmail`) asks for a recipient email.
- SendGrid is stored by the save code but is not offered as a card on this tab.
- Link to the full Email Settings page (domains and senders) at `/settings/email`.
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Provider card | Selects SMTP, External or SES. | Saved with Save settings / `settings.edit` |
| Test Email Provider | Sends a test email to the recipient you type, using the saved provider. | `POST /settings/test-email` / `settings.edit` |
| Copy (SES webhook URL) | Copies the SNS endpoint URL. | Client-side |
| Save settings | Saves the Email tab. | `POST /settings/save` (section=email or all) / `settings.edit` |
| Test SMTP | Tests the SMTP login and sending. | `POST /settings/test-smtp` / `settings.edit` |
### Step by step
1. Pick the provider card.
2. Fill its credentials. Set From email and From name.
3. Click **Save settings**.
4. Click **Test Email Provider**, enter a recipient and check the inbox.
### Rules and limits
- Provider values allowed: `smtp`, `sendgrid`, `cheerio` (External) or `ses`. Anything else in section `email`: "Choose SMTP, SendGrid, External, or Amazon SES." (HTTP 422).
- SES max send rate: limited to 1 to 1000. Empty clears it.
- SES bounce tracking: SNS notifications go to the public SES webhook. Status is shown on the Email Settings page.
- Email test needs a valid recipient: "A valid recipient email is required." (HTTP 422).
- Passwords and secret keys are masked. Blank keeps the stored value.
- Email compliance: the business postal address is saved from the Email Settings page (section `email_compliance`).
### If something goes wrong
- SMTP test fails: check host, port, encryption (TLS or SSL), username and app password. The toast shows the provider error text.
- SES test fails: check access key, secret, region and that the From email is a verified identity.
- External email: pick a default campaign, then test.

## Settings > Webhooks
> **Pre-requisites**
> - `settings.edit` for buttons that save. A public HTTPS base is needed for the provider to reach the app (use a tunnel for local testing).
**Where:** `/settings` (tab Webhooks) | **Permission:** `settings.edit` for actions | **Controller:** `Settings::setupWebhook` (actions `generate_token`, `auto_public_url`, `save_public_url`, `test_challenge`)
Helper for the inbound webhook setup of the active provider. Shows the steps and the callback URL to paste in the provider console.
### What you see on the screen
- **Setup wizard** with 3 steps and status marks (done or pending):
1. Verify token exists.
2. Public HTTPS base is set.
3. Ready (both done).
- **Webhook Verify Token** (read-only field), **Generate + Save** button (`btnGenerateVerifyToken`), **Copy** button (`btnCopyVerifyToken`).
- **Public HTTPS base** (input), **Auto** button (`btnAutoPublicBase`, detects a local tunnel or the live domain), **Save** button (`btnSavePublicBase`).
- **Callback URL** (editable), **Copy** button (`btnCopyPublicCallback`), **Save URL** button (`btnSavePublicCallback`).
- Mode and source badges (local or live) and an auto hint.
- **Test local verify** button (`btnTestWebhookChallenge`) and a result line.
- Local callback default: `/webhooks` (alias `/webhook`).
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Generate + Save (verify token) | Creates a new random verify token and saves it. | `POST /settings/setup-webhook` (action generate_token) / `settings.edit` |
| Copy (verify token, callback) | Copies the value. | Client-side |
| Auto | Detects the public base (tunnel or live domain). | `POST /settings/setup-webhook` (action auto_public_url) / `settings.edit` |
| Save (public base) | Saves the public HTTPS base. | `POST /settings/setup-webhook` (action save_public_url) / `settings.edit` |
| Save URL (callback) | Saves the callback URL. | `POST /settings/setup-webhook` (action save_public_url) / `settings.edit` |
| Test local verify | Runs the webhook verify challenge locally. | `POST /settings/setup-webhook` (action test_challenge) / `settings.edit` |
### Step by step
1. Click **Generate + Save** for the verify token. Copy it.
2. Enter the public HTTPS base (or click **Auto**), then **Save**.
3. Copy the callback URL into the provider's webhook console. Use the same verify token.
4. Click **Test local verify** to check.
### Rules and limits
- Verify token: must exist before the test. Otherwise: "Generate verify token first (Step 1)." (HTTP 422).
- Step 2 counts as done only when the public base starts with `https://`.
- Webhook payloads are signed with the App Secret (Meta) or the webhook secret (External). Unsigned payloads are accepted only in development mode (see the Webhooks section in the API part of this guide).
- Activity log: not verified for these actions.
### If something goes wrong
- Test local verify fails: the public base is wrong or not reachable (tunnel stopped), or the verify token differs from the provider console.
- Provider console says verification failed: the callback URL must be HTTPS and must match exactly.

## Settings > ElintOm POS
> **Pre-requisites**
> - `settings.edit`. An ElintOm domain URL and an Api3 private key from ElintOm.
**Where:** `/settings` (tab ElintOm POS) | **Permission:** `settings.edit` for save and sync, `settings.view` for test | **Controllers:** `Settings::testElintOm`, `Settings::syncElintOm`, `Settings::save` (section `elintom`)
Connects the app to the ElintOm point-of-sale (POS). Customers and leads can be synced, and voice ordering uses the same menu and customer lookup.
### What you see on the screen
- Section "POS integration" with a switch (ElintOm enabled), **ElintOm domain URL**, **Api3 private key** (masked).
- **Test connection** button (`btnTestElintOm`) and a result box.
- **Sync leads now** button (`btnSyncElintOmSettings`).
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Test connection | Tests the saved URL and key. Uses the form values if edited. | `POST /settings/test-elintom` / `settings.view` |
| Sync leads now | Syncs leads / customers from ElintOm now. Saves the form first. | `POST /settings/sync-elintom` / `settings.edit` |
| Save settings | Saves the ElintOm fields. | `POST /settings/save` (section=elintom or all) / `settings.edit` |
### Step by step
1. Enter the ElintOm domain URL and the Api3 private key.
2. Switch ElintOm on.
3. Click **Test connection**, then **Save settings**.
4. Click **Sync leads now** to pull customers.
### Rules and limits
- Key is masked and kept if left blank.
- Sync result shows counts. Errors show the exception message (HTTP 500).
- Contacts added through an API key go to ElintOm only while that key's Customer Sync is on (API Keys tab).
### If something goes wrong
- Test fails: check the domain URL (no trailing path mistakes) and that the key is the Api3 private key.

## Settings > AI
> **Pre-requisites**
> - `settings.edit` to save. A Gemini API key from Google AI Studio (provider: Google Gemini).
> - For the AI Voice Agent: a voice agent URL and API key, or the platform voice agent (use platform).
> - Users must exist for hand-over (active users are listed).
**Where:** `/settings` (tab AI) | **Permission:** `settings.edit` to save; `settings.view` to open | **Controllers:** `Settings::testAi` (`POST /settings/test-ai`), `Settings::testVoiceAgent` (`POST /settings/test-voice-agent`), `Settings::save` (section `ai` and `voiceagent`)
AI auto-bot for WhatsApp replies (Gemini), guardrails for the bot, the AI voice agent and the safety notes.
### What you see on the screen
- Header buttons: **Expand all** (`aiAccExpand`), **Collapse all** (`aiAccCollapse`).
- Accordion **Bot** (`aiAccBot`):
- Switch **Enable AI Auto-Bot**.
- AI Provider: Google Gemini (only option, recommended).
- Model: Gemini Flash (Latest and Recommended), Gemini 2.5 Flash.
- Gemini API Key (masked, show/hide).
- **Test Connection** button (`btnTestAi`).
- Business / Brand Name.
- System Instructions and Business FAQ (knowledge base text).
- Accordion **Guardrails** (`aiAccGuard`):
- Max Consecutive AI Replies (default 3).
- Cooldown Between Replies (seconds, default 3).
- Human Takeover Keywords (comma separated).
- Hand-over agent (dropdown: "Nobody (notify the team only)" or an active user).
- Hand-over Message (up to 500 characters).
- Accordion **AI Voice Agent** (`aiAccVoice`):
- Switch **Enable** and switch **Use the platform's voice agent**.
- Voice agent URL, API key (masked), Max calls queued per hour (default 50), consent switch.
- **Save** (`btnSaveVoiceAgent`) and **Test connection** (`btnTestVoiceAgent`) buttons.
- Accordion **Safety** (`aiAccSafety`): information only. Built-in Meta safety and Live Chat Copilot (agents can ask the AI for a reply or a summary in the chat).
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Expand all / Collapse all | Opens or closes all accordions. | Client-side |
| Test Connection (AI) | Calls Gemini with the key and model. | `POST /settings/test-ai` / `settings.view` |
| Save (voice agent) | Saves the voice agent fields (section voiceagent). | `POST /settings/save` (section=voiceagent) / `settings.edit` |
| Test connection (voice agent) | Tests the voice agent URL and key. | `POST /settings/test-voice-agent` / `settings.edit` |
| Save settings | Saves the Bot and Guardrails fields with the form. | `POST /settings/save` (section=ai or all) / `settings.edit` |
| Show / hide eye buttons | Shows or hides a masked key. | Client-side |
### Step by step
1. Open **Bot**. Enter the Gemini API key, pick the model and business name.
2. Write the system instructions and FAQ.
3. Click **Test Connection**.
4. Open **Guardrails**. Set max replies, cooldown, takeover keywords and the hand-over agent and message.
5. Switch on **Enable AI Auto-Bot**. Click **Save settings**.
### Rules and limits
- Consecutive replies and cooldown defaults are 3 and 3 when empty.
- Hand-over message is cut to 500 characters.
- Hand-over agent must be an active user, or 0 (nobody).
- AI API key and voice key are masked and kept if blank.
- Guardrail behaviour (from the field names; exact runtime behaviour not fully verified): the bot stops after the max consecutive replies, waits for the cooldown, and hands over to a person when a takeover keyword is seen.
- Voice agent: max calls per hour defaults to 50 when empty. Save of the voice agent is logged (module `settings`, "AI voice agent settings saved").
- AI replies inside Team Inbox are separate: agents use Copilot (see the Top bar section).
### If something goes wrong
- Test Connection fails: check the Gemini key and that the model is available for the key.
- Bot does not reply: check Enable AI Auto-Bot, the cooldown, and that the chat is not already with an agent.
- Voice agent test fails: check URL and API key.

## Settings > Business Hours
> **Pre-requisites**
> - `settings.edit` to save.
**Where:** `/settings` (tab Business Hours) | **Permission:** `settings.edit` to save | **Controller:** `Settings::save` (section `business_hours`); inbox rules in section `inbox_rules`
Opening hours, the away message, auto-assign of new chats, the response-time target and the customer satisfaction (CSAT) survey.
### What you see on the screen
- **Send an away message outside business hours** switch (`bhEnabled`).
- Table: Day, Open (checkbox), From, To (one row per weekday).
- **Away message** (text, `bhAway`).
- **Auto-assign new chats** switch and the list of agents (checkboxes) who receive chats.
- **Response time target** (minutes, `irSla`).
- **Customer satisfaction (CSAT)** switch, **Question** (`irCsatQ`), **Thank-you message** (`irCsatT`).
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Save settings | Saves hours, away message, inbox rules and CSAT. | `POST /settings/save` (section=business_hours, inbox_rules or all) / `settings.edit` |
### Step by step
1. Switch on the away message if you want it. Set the open days and times and the away message.
2. Switch on auto-assign and tick the agents.
3. Set the response-time target. Switch on CSAT and write the question and thank-you message.
4. Click **Save settings**.
### Rules and limits
- Opening time must be before closing time: "Business hours: opening time must be before closing time for <DAY>."
- Away message cannot be empty while business hours are on: "Away message cannot be empty while business hours are enabled."
- Auto-assign needs at least one agent: "Pick at least one agent for auto-assign."
- Response-time target: between 0 and the maximum minutes allowed (value in code). Otherwise: "Response time target must be between 0 and N minutes."
- CSAT on needs a question: "Enter the satisfaction question to switch CSAT on." Default question: "How would you rate our support? Reply with a number from 1 (poor) to 5 (excellent)."
- Question is cut to 500 characters.
- The first-response alerts use the response-time target (cron `inbox:sla-check` every 5 minutes).
- Ratings appear on Reports > Agents.
### If something goes wrong
- Save message about hours: fix the row whose closing time is not after opening time.
- Auto-assign does not happen: check agents are ticked and auto-assign is on.

## Settings > Payments (customer payment links)
> **Pre-requisites**
> - `settings.edit`. Razorpay account of the client (Key ID and Key Secret). This is the client's own Razorpay for payment links sent to their customers. It is not the platform wallet gateway.
**Where:** `/settings` (tab Payments) | **Permission:** `settings.edit` to save | **Controller:** `Settings::save` (section `payments`)
Stores the client's Razorpay keys so the app can send payment links to customers in chat.
### What you see on the screen
- Section "Collect payments from your customers".
- **Razorpay Key ID** (`custRzpKeyId`), must start with `rzp_live_` or `rzp_test_`.
- **Razorpay Key Secret** (masked, `custRzpKeySecret`).
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Save settings | Saves the keys (section payments). The format of the Key ID is checked on save. | `POST /settings/save` (section=payments or all) / `settings.edit` |
### Step by step
1. Paste the Key ID and Key Secret from your Razorpay dashboard.
2. Click **Save settings**.
### Rules and limits
- Key ID format: `rzp_live_xxxxxxxx` or `rzp_test_xxxxxxxx`. Otherwise: "Razorpay Key ID must look like rzp_live_xxxxxxxx or rzp_test_xxxxxxxx."
- Key Secret is required: "Enter the Razorpay Key Secret."
- Saving an empty Key ID removes the keys: "Payment keys removed."
- Activity log: "Updated customer payment (Razorpay) keys" (module `settings`).
- Secret stored encrypted and masked.
### If something goes wrong
- Format error: copy the Key ID again. Use the live or test key matching your account.
- Payment link not created: check that the keys are saved and the account is active.

## Settings > Cart Reminders (WooCommerce and Shopify)
> **Pre-requisites**
> - `settings.edit` to save and run actions. `settings.view` to see.
> - An approved WhatsApp template (only templates with status APPROVED are listed).
> - Store connection: WooCommerce delivery URL and secret, or Shopify webhook URL and signing key, set in the store.
> - Cron `queue:process` must run (reminders are queued as messages).
**Where:** `/settings` (tab Cart Reminders); data: `/settings/cart-reminders/data` | **Permission:** `settings.edit` / `settings.view` | **Controllers:** `Settings::saveCartReminders`, `Settings::cartRemindersData`, `Settings::sendCartReminder`, `Settings::rotateCartSecret`
Sends a WhatsApp reminder to customers who leave a cart in the store. Shows the alerts, counts and the cart list.
### What you see on the screen
- Alerts box (`crAlerts`) with store health (from the store health check).
- Summary (`crSummary`): counts of carts by status.
- **Reminder settings** accordion (`crAccSettings`):
- Switch **Send WhatsApp reminders for abandoned carts** (`crEnabled`).
- **Approved template** (dropdown, `crTemplate`) and the language (`crLang`, filled from the template).
- **Send after (min)** (`crDelay`, default 60, range 2 to 10,080).
- **Max reminders** (`crMax`, default 2, range 1 to 3).
- **Gap (hours)** (`crGap`, default 24, range 1 to 168).
- **Country code** (`crCc`, default 91).
- Switch **My checkout asks customers for WhatsApp consent (record it as opt-in)** (`crOptin`).
- Switch **Create a contact when a customer signs up on the store** (`crSyncCustomers`, default on).
- Switch **My signup form asks customers for WhatsApp consent (record it as opt-in)** (`crCustomerOptin`).
- **WooCommerce** accordion (`crAccWoo`): Delivery URL (read-only, copy), Secret (`crSecret`), **Rotate** button (`crRotate`).
- **Shopify** accordion (`crAccShopify`): Webhook URL (read-only), Shopify signing key (`crShopifySecret`).
- **Abandoned carts** accordion (`crAccCarts`) with count (`crCartCount`) and a table (`crRows`): Store, Customer, Items, Total, Status, Reminders, Last activity, Action.
- Expand all (`crExpand`) and Collapse all (`crCollapse`) buttons.
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Save settings (Cart Reminders form) | Saves the reminder settings. | `POST /settings/cart-reminders` / `settings.edit` |
| Rotate (WooCommerce secret) | Creates a new webhook secret. Update it in the store. | `POST /settings/cart-reminders/rotate` / `settings.edit` |
| Send now (cart row) | Sends the reminder for one cart now (ignores the delay). | `POST /settings/cart-reminders/{id}/send` / `settings.edit` |
| Copy (delivery URL, webhook URL) | Copies the store URL. | Client-side |
| Expand all / Collapse all | Opens or closes the accordions. | Client-side |
| Cart panel auto-refresh | Reloads alerts, summary and rows from the data endpoint (a separate refresh button is not verified). | `GET /settings/cart-reminders/data` / `settings.view` |
### Step by step
1. Pick an approved template and check the language.
2. Set delay, max reminders, gap and country code.
3. Set the consent switches. Click **Save settings**.
4. Copy the delivery URL and secret (WooCommerce) or the webhook URL and signing key (Shopify) into the store.
5. Watch the cart list. Use **Send now** for a cart if needed.
### Rules and limits
- Delay: 2 to 10,080 minutes. Reminders: 1 to 3. Gap: 1 to 168 hours. Values are clamped to these ranges on save.
- Country code: digits only.
- Only approved templates are listed (max 200).
- Platforms: WooCommerce and Shopify. The Woo and Shopify secrets are shown masked after save.
- Activity log: "Cart reminder settings saved" (update, module `cart_recovery`); "Cart reminder sent manually" (send); "Cart reminder webhook secret rotated" (update).
- Cart statuses: Waiting (open), Reminded, Recovered, Skipped.
- Reminders stop after the max count. Gap is the time between two reminders.
### If something goes wrong
- Reminders not sent: check that reminders are on, a template is selected, the store sends the webhook (check the cart list), and cron `queue:process` runs.
- Store webhook rejected ("Invalid signature."): copy the secret again after rotate. Shopify: check the signing key.
- Send now fails: the message in the response explains it (for example template not approved).

## Settings > API Keys (developer keys and connectors)
> **Pre-requisites**
> - `settings.edit` to generate, revoke or change Customer Sync. `settings.view` to see the list.
> - The client must have at least one active user (the key is owned by the main admin user of the client).
**Where:** `/settings` (tab API Keys) | **Permission:** `settings.view` / `settings.edit` | **Controllers:** `Settings::generateApiToken`, `Settings::toggleApiTokenSync`, `Settings::deleteApiToken`, `Settings::mcpServer`
Creates the keys that outside systems use to call the REST API (`/api/v1`). Also shows the MCP connector for AI tools and the API usage table.
### What you see on the screen
- Header links: **Interactive API Docs** (`/api/docs`), **Outgoing webhooks** (`/webhook-endpoints`).
- **Connect AI (MCP)** card (`mcpConnectBody`): URL for URL-based clients (ChatGPT, OAuth sign-in), **Copy URL**; JSON config for Claude, Antigravity, Cursor with **Copy JSON** (`btnCopyMcpConfig`, `mcpConfigJson`); **Download connector** (file `sateri-mcp.mjs`).
- **Generate key** card: Key Description / Client Name (input, default "External API Client"), **Generate Secret Key** (`btnGenerateApiKey`). After creation a box shows the new key once with **Copy Key** (`btnCopyNewKey`) and a close button.
- **Active API Keys** table (`apiTokensTable`): Name, Token Identifier, Created, Last Used, Calls (30 days), Customer Sync (switch), Actions (Revoke).
- **Recent API calls** table (`apiRecentCallsTable`): Time, API Key, Request, Status, IP / Client, Time taken.
- Copy buttons for the base URL `/api/v1`.
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Interactive API Docs | Opens the API docs page. | `GET /api/docs` (public) |
| Outgoing webhooks | Opens the outgoing webhook endpoints screen. | `GET /webhook-endpoints` / see that screen |
| Copy URL / Copy JSON | Copies the MCP URL or JSON. | Client-side |
| Download connector | Downloads `sateri-mcp.mjs` (needs Node.js). | `GET /settings/mcp-server` / `settings.view` |
| Generate Secret Key | Creates a new API key with full access (`*`). Shows it once. | `POST /settings/api-tokens/generate` / `settings.edit` |
| Copy Key | Copies the new key. | Client-side |
| Customer Sync switch (per key) | Turns Customer Sync on or off for that key. | `POST /settings/api-tokens/{id}/sync` / `settings.edit` |
| Revoke (trash button) | Deletes the key. It stops working at once. Confirm first. | `POST /settings/api-tokens/{id}/delete` / `settings.edit` |
### Step by step
**Task: Create an API key for an outside system**
1. Type a name in **Key Description / Client Name**.
2. Click **Generate Secret Key**. Copy the key at once (it is shown only once).
3. Use it as the Bearer token or X-API-Key in the REST API. See the REST API section of this guide.

**Task: Revoke a key**
1. In **Active API Keys**, click the trash button on the key.
2. Confirm. The key stops working.
### Rules and limits
- Key name defaults to "External API Client" when empty.
- Keys made here have full access (`*`). Scoped keys are made by other tools (see REST API section).
- Owner: the client's main admin user (super-admin, super_admin or admin first). If there is no active user: "This client has no active admin user to own the API key. Add an active user first." (HTTP 422).
- Customer Sync on: contacts added through this key go to ElintOm (LMS) only while it is on.
- Activity log: "API key generated: <name>" (create, module `api_tokens`); "API key customer sync on/off" (update); "API key revoked" (delete).
- Usage counts: last 30 days (`usageByToken`), recent calls: last 50 rows.
- The MCP connector file is served with the current base URL and tenant, and no key is inside the file.
### If something goes wrong
- "Permission denied." on Generate: the user lacks `settings.edit`.
- 401 from the API: the key is revoked or wrong. Generate a new key.
- Recent calls show 401 or 403: check the key and its permissions.

## Settings > Email Settings (`/settings/email`)
> **Pre-requisites**
> - `settings.view` (client users allowed). Adding or deleting domains and senders needs the Email Manager permissions (`emails.send` or `emails.view`, see the Email Manager section).
> - Amazon SES must be the active email provider for domain and sender actions. Set it on the Settings > Email tab (platform admin).
**Where:** `/settings/email` | **Permission:** `settings.view` | **Controller:** `Settings::email`
The client's email setup page: sending domains (DNS records and verification), From addresses (senders), bounce tracking and the business postal address for email footers.
### What you see on the screen
- Breadcrumb: Email Manager > Email Settings.
- Provider line: the active provider and a note when SES is not ready (missing access key or secret).
- **Bounce & Delivery Tracking** card (status from the SES bounce tracking service).
- **Business postal address** (textarea, `email_company_address`), saved with section `email_compliance`. Used in email footers for compliance.
- **Domains** table: Domain / DKIM, MAIL FROM, Status, Last Checked, Actions.
- **Senders** table: From Name, Email, Domain, Use, Status, Default, Actions (Make default).
- **Add domain** form: Domain, DMARC Policy.
- **Add sender** form: From Name, From Email, Use for (purpose), "Make this the default sender for the selected use", Cancel.
- Buttons on the page: **Change Provider** and **Add Credentials** (links to Settings > Email tab, `/settings#tabEmail`).
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Save (business postal address) | Saves the postal address. | `POST /settings/save` (section=email_compliance) / `settings.edit` (this section is allowed for client users) |
| Add domain / DKIM verify / Check | Adds a sending domain and checks DNS status (SES identity). | `POST /email-manager/ses-identities` and `POST /email-manager/ses-identities/check` / permission as checked by EmailManager (not verified here) |
| Add sender | Adds a From address (SES sender). | `POST /email-manager/ses-senders` / permission as checked by EmailManager (not verified here) |
| Make default | Makes a sender default for a use. | `POST /email-manager/ses-senders/{id}/default` / permission as checked by EmailManager (not verified here) |
| Bounce tracking connect | Connects SES bounce and complaint notifications. | `POST /email-manager/ses-bounce-tracking` / (see Email Manager) |
| Change Provider / Add Credentials | Opens Settings > Email (platform admin only; clients are redirected). | `GET /settings#tabEmail` |
### Rules and limits
- Business postal address: text with line breaks. Used in the footer of marketing emails.
- Domains and senders are read from the email sender table, only for SES rows.
- DMARC policy: values as offered in the dropdown on the page (`none` is the recommended start, shown with monitor-only text).
- Activity logs for domain and sender changes are written by the Email Manager actions (see that section).
- Client users: the "Change Provider" and "Add Credentials" links go to the Settings screen, which clients cannot open. Use them only as a platform admin.
### If something goes wrong
- SES not ready: enter the access key and secret on the Settings > Email tab (platform admin).
- DNS status stays pending: publish the DNS records shown for the domain, then click Check.
- Client sees the redirect "Settings are managed by your platform administrator.": expected for the Change Provider and Add Credentials links.

## Settings > MCP server (`/settings/mcp-server`)
> **Pre-requisites**
> - `settings.view`. Node.js on the computer where the connector runs.
> - The file `tools/sateri-mcp/server.mjs` must exist on the server (else "Connector file not found.").
**Where:** `/settings/mcp-server` | **Permission:** `settings.view` | **Controller:** `Settings::mcpServer` (platform: `PlatformClients::clientMcpServer`)
Downloads the connector program for AI tools (Claude, Cursor, Antigravity, ChatGPT by URL). The connector lets the AI tool call this client's workspace through the REST API.
### What you see on the screen
- The file is a download, not a page. Opening the URL starts the download of `sateri-mcp.mjs`.
- Connection setup (instructions and the JSON) is on the Settings > API Keys tab.
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Download connector | Downloads `sateri-mcp.mjs`. | `GET /settings/mcp-server` / `settings.view` |
### Rules and limits
- The file is sent as attachment, content type `text/javascript`.
- The connector file contains no secret. The API key is pasted into the AI tool configuration.
- Save the file as `C:/sateri-mcp/sateri-mcp.mjs` (or change the path in the JSON), then restart the AI tool. Needs Node.js.
- Platform admin uses `/platform/clients/{key}/settings/mcp-server` for the same file.
### If something goes wrong
- "Connector file not found.": the server is missing the connector file. Contact the platform admin.
- AI tool cannot connect: check the key, the URL and that Node.js is installed.

## Top bar > Notifications (bell)
> **Pre-requisites**
> - Any signed-in user. Each user sees their own notifications.
> - Browser alerts need the browser's permission (optional).
**Where:** top bar bell icon (`#navNotifToggle`) | **Permission:** signed in (no extra permission) | **Controllers:** `Notifications::poll`, `Notifications::markRead`, `Notifications::markAllRead`
Shows unread notifications for the signed-in user. New items pop up as live toasts.
### What you see on the screen
- Bell icon with a red badge (unread count; hidden at 0).
- Panel header: "N unread" or "You're all caught up".
- **Mark all read** button (disabled when there are no unread items).
- List of the latest unread notifications (the poll returns up to 12 by default, max 30).
- Footer: **Enable browser alerts** button (asks the browser for notification permission).
- Live toast stack (`notifLiveStack`) for new items.
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Bell | Opens the notification panel. | Client-side |
| Mark all read | Marks every unread notification of this user as read. | `POST /notifications/read-all` / signed in |
| Item mark read | Marks one notification as read. | `POST /notifications/{id}/read` / signed in |
| Enable browser alerts | Asks the browser to allow desktop notifications. | Browser prompt (client-side) |
| Toast (new item) | Shows a new notification as it arrives. | `GET /notifications/poll` (polled) |
### Step by step
1. Click the bell to see the latest unread items.
2. Click **Mark all read** to clear the badge.
3. Click **Enable browser alerts** if you want alerts when the tab is in the background.
### Rules and limits
- Polling: about every 2.5 seconds while the tab is visible and 8 seconds while hidden. The server can change the speed within 1.5 to 10 seconds.
- Poll returns unread items for this user and any new items after the last seen id.
- Mark read and mark all read are per user. They do not change other users' items.
- Not signed in: HTTP 401 "Unauthorized.".
- The notification list text is built by the notification model (types not listed here).
### If something goes wrong
- No live toast: browser alerts not enabled, or the tab is hidden. Refresh the page.
- Badge stays: click **Mark all read**.

## Top bar > Sync status (refresh icon)
> **Pre-requisites**
> - The user needs the permission of each sync job: ElintOm customers needs `contacts.import`; templates needs `templates.sync`.
> - ElintOm must be set up for the ElintOm job (Settings > ElintOm POS).
**Where:** top bar refresh icon (`#navSyncToggle`, panel `#navSyncMenu`) | **Permission:** per job (see above) | **Controllers:** `AutoSync::run` (`POST /sync/auto`), `AutoSync::tick` (`POST /sync/tick`)
Shows the background sync of this client (ElintOm customers and WhatsApp templates) and lets you run it now.
### What you see on the screen
- Refresh icon in the top bar. A red "!" badge shows when a job has an error.
- Panel header: "Runs automatically every 15 minutes".
- **Sync now** button (`#navSyncNow`, shows "Syncing..." while running).
- List of jobs with their last result (`#navSyncList`).
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Sync now | Runs all sync jobs the user may run, now (force). | `POST /sync/auto` (job, force=1) / per job permission |
| Background run | Runs due jobs about once a minute while the tab is visible. | `POST /sync/tick` / signed in |
### Rules and limits
- Each job runs on its own. One failure does not stop the others.
- Jobs are throttled per client database: a job runs at most every 15 minutes (900 seconds) unless forced.
- Jobs: ElintOm customers (`elintom`, permission `contacts.import`) and Templates (`templates`, permission `templates.sync`). External platform contacts are synced only by hand (Contacts > More).
- Unknown job: "Unknown sync job." (HTTP 422). No permission: permission denied (HTTP 403 for AJAX).
- The tick also publishes due scheduled social posts (see the Background workers table).
### If something goes wrong
- Red "!" badge: open the panel to see the error text. Fix the ElintOm or template setup, then click **Sync now**.
- "Syncing..." never ends: reload the page. The sync request has a long timeout (about 5 minutes).

## Top bar > Global search (`/search`)
> **Pre-requisites**
> - Any signed-in user. Results depend on permissions: contacts need `contacts.view`, templates need `templates.view`, messages need `chat.view`.
**Where:** top bar search box (`#gsearchInput`, placeholder "Search contacts, templates, messages") and `GET /search` | **Permission:** per group (see above) | **Controller:** `Search::index`
Quick search across contacts, templates and chat messages. Shows up to 5 results per group.
### What you see on the screen
- Search box in the top bar. Results drop down under it (`#gsearchResults`).
- Three groups: **Contacts** (name, mobile, email), **Templates** (name), **Messages** (message text).
- Groups you cannot view are not shown.
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Search box (typing) | Runs the search as you type. | `GET /search?q=` / per group permission |
### Step by step
1. Click the search box and type at least 2 characters.
2. Pick a result to open it.
### Rules and limits
- Minimum 2 characters. The text is cut to 100 characters.
- Up to 5 results per group.
- Messages group needs at least 3 characters.
- Contacts group searches name, mobile and email (match type not verified). Templates group matches the name. Messages group matches the message text and joins the contact.
- Results are limited to the current client database.
- The sidebar has a separate "Search menu..." box that only filters menu items (client-side).
### If something goes wrong
- No results: type more characters, or check the group permission.
- Group missing: the user lacks that group's view permission.

## Top bar > AI Copilot (drawer)
> **Pre-requisites**
> - Permission `ai.use`.
> - AI enabled and configured in Settings > AI (Gemini key). If AI is off, the button is hidden and "AI Assistant & Gemini Auto-Bot is disabled in Settings." is returned.
**Where:** top bar button **AI Copilot** (`#btnOpenAiCopilot`), drawer partial `partials/ai_copilot_drawer.php` | **Permission:** `ai.use` | **Controllers:** `AiCopilot::ask` (`POST /copilot/ask`), `AiCopilot::history` (`GET /copilot/history`)
Screen-aware assistant for the WhatsApp automation app. It knows the screen you are on, answers questions and can draft a workflow.
### What you see on the screen
- Drawer titled "AI Copilot" with the subtitle "Screen-aware WhatsApp Automation Assistant".
- Context label "Active: Current Page" and a status label ("Detecting...").
- **History** list (prompt history, loaded from the server).
- **Reset** button (clears the conversation on screen; server-side clearing not verified).
- Suggested prompts for the current screen.
- Chat area with a greeting and the answers.
- Input box for the question or instruction.
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| AI Copilot (top bar) | Opens the drawer. | Client-side / `ai.use` |
| Send (prompt) | Sends the question with the current screen context. | `POST /copilot/ask` / `ai.use` |
| History | Loads recent prompts. | `GET /copilot/history` / `ai.use` |
| Reset | Clears the on-screen conversation. | Client-side |
| Suggested prompt | Fills the input with a prompt for this screen. | Client-side |
### Step by step
1. Open the page you need help with.
2. Click **AI Copilot** and type the question or instruction.
3. Read the answer. If the answer includes a workflow draft, review it before you use it.
### Rules and limits
- Prompt: must not be empty ("Please provide an instruction or question." HTTP 422). Maximum 4,000 characters ("Prompt exceeds maximum limit of 4000 characters." HTTP 422).
- Rate limit: per user and per IP, checked each minute (the exact number is in code, not listed here). Above the limit: HTTP 429 "Rate limit exceeded. Please wait a minute before sending another prompt." (user) or "Too many requests from this IP. Please wait a minute." (IP).
- A large workflow can take up to about 150 seconds. One automatic retry runs if the workflow fails validation.
- A workflow draft (`apply_workflow`) must have nodes. Limits: up to 300 nodes and 600 edges. The draft is checked the same way as a manual save.
- Replies follow the language of the prompt (English, Marathi or Hindi).
- Every prompt is written to the activity log: action `copilot_prompt`, module `ai_copilot`, with the action type and screen.
- Not signed in: HTTP 401 "Unauthenticated. Please log in.".
- Whether a workflow draft is saved automatically is not verified; review it before you rely on it.
### If something goes wrong
- Button missing: AI is off in Settings > AI, or the user lacks `ai.use`.
- "AI Assistant & Gemini Auto-Bot is disabled in Settings.": enable AI in Settings > AI (platform admin).
- "Rate limit exceeded...": wait a minute.
- "Sorry, I could not process your request: ...": check the Gemini key and try again.

## Top bar > User menu (profile dropdown)
> **Pre-requisites**
> - Signed in.
**Where:** top bar user name and avatar (`.user-menu-toggle`) | **Permission:** signed in; Connect WhatsApp needs `settings.edit` and Meta provider | **Controllers:** `Auth::logout` (`/logout`), `MetaEmbeddedSignup` (Connect WhatsApp)
The menu at the top right. Shows who is signed in and gives account actions.
### What you see on the screen
- Avatar, user name, role name and email.
- Country and currency chips (from the client's country and wallet currency), when set.
- WhatsApp identity block: "Connected" status (see the WhatsApp identity chip below).
- **Connect WhatsApp** button (`#btnConnectWhatsApp`): only with `settings.edit` and the Meta provider. Starts Meta Embedded Signup.
- **Sign out** button.
- There is no profile page or change-password page in the routes. Password changes use the forgot-password flow.
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Connect WhatsApp | Starts Meta Embedded Signup and saves the connection. | `POST /settings/embedded-signup` / `settings.edit` (client allowed) |
| Sign out | Ends the session. | `GET or POST /logout` / signed in |
| Forgot password (login page) | Starts password reset by email or WhatsApp OTP. | `GET or POST /forgot-password`, `GET or POST /reset-password/otp` (rate limit 20 per 600 s) |
### Step by step
**Task: Connect WhatsApp (Meta)**
1. Open the user menu and click **Connect WhatsApp**.
2. Complete the Meta sign-in steps shown by Meta.
3. Wait for the success message. The identity block shows Connected.

**Task: Reset a forgotten password**
1. On the login page, click Forgot password.
2. Follow the steps and enter the OTP.
### Rules and limits
- Connect WhatsApp is hidden when the provider is not Meta, or the user lacks `settings.edit`.
- Embedded Signup needs the Meta app and config id (Settings > Provider).
- Login attempts are throttled (per email and IP) by the login throttle.
- Sign out ends the current session (`Auth::logout`).
### If something goes wrong
- Connect WhatsApp button missing: the provider is not Meta or the user lacks `settings.edit`.
- Connect fails with "Missing Embedded Signup auth code.": start again.
- Not allowed to change password from the menu: use the forgot-password flow.

## Top bar > WhatsApp identity chip
> **Pre-requisites**
> - Meta Cloud API as the WhatsApp provider, with a connected number.
> - `settings.view` to see the chip in the user menu block (layout check).
**Where:** user menu WhatsApp block (status "Connected", country and currency) | **Permission:** `settings.view` for the chip | **Controllers:** `WaIdentity::refresh` (`GET or POST /wa-identity/refresh`), `WaIdentity::avatar` (`GET /wa-identity/avatar`)
Shows the verified WhatsApp Business identity (name, phone and profile picture from Meta) for this client.
### What you see on the screen
- Status text "Connected".
- Country name with dial code and the wallet currency (when set).
- Business profile picture and name (fetched from Meta, shown through the local avatar route). Exact layout not verified.
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Refresh identity | Reloads the verified name, phone and picture from Meta. | `POST /wa-identity/refresh` (csrf) / not verified |
| Avatar image | Serves the saved profile picture. | `GET /wa-identity/avatar` / signed in |
### Rules and limits
- Read from Meta. No change is made to the WhatsApp number from this block.
- The avatar is stored locally and served by the app.
### If something goes wrong
- "Connected" not shown: check the Meta provider and the connection in Settings > Provider.
- Picture missing: refresh the identity.

## Top bar > Wallet chip
> **Pre-requisites**
> - `settings.view` and the Meta provider.
**Where:** top bar chip (`.wallet-chip`) linking to `/wallet` | **Permission:** `settings.view` | **Controller:** `Wallet::index` (page)
Shows the current WhatsApp wallet balance on every page. Turns red when the balance is low or empty.
### What you see on the screen
- Wallet icon, balance with 2 decimals (wallet currency).
- Red style when the wallet is low or empty. Tooltip: "WhatsApp wallet is empty", "WhatsApp wallet balance is low" or "WhatsApp wallet".
- Shown only when the user has `settings.view` and the provider is Meta. How the chip looks when the wallet is off: not verified.
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Wallet chip | Opens the WhatsApp wallet page. | `GET /wallet` / `settings.view` |
### Rules and limits
- Low state: balance below the low-balance alert. Empty: balance 0 or below.
- The wallet currency is aligned to the client country on page load.
- See the Wallet section for the details.

## Top bar > Clock and menu search
> **Pre-requisites**
> - None.
**Where:** top bar clock (`#navAppClock`) and sidebar box "Search menu..." (`#sidebarMenuSearch`) | **Permission:** none
### What you see on the screen
- Clock in the client's app timezone (time and date).
- Sidebar search box that filters menu items as you type.
### Rules and limits
- The clock uses the timezone from Settings > App.
- The menu search runs in the browser. It does not search data.

## API > REST API v1 (authentication, scopes and endpoints)
> **Pre-requisites**
> - An API key made in Settings > API Keys (`sc_live_...`), or a user JWT from `POST /api/auth/login`, or an OAuth token (URL-based MCP clients).
> - Scoped keys need the ability names listed below. Full keys (`*`) use the role permissions of the key owner.
> - Scheduled sends need the WhatsApp provider and wallet set up (see the Settings and Wallet sections).
**Where:** `/api/v1/...` (base URL: `<app>/api/v1`) | **Permission:** per endpoint (see tables) | **Controllers:** `Api\V1\*` controllers; auth in `Filters/ApiAuthFilter`; envelope in `BaseV1Controller`
The REST API lets outside systems read and write contacts, send WhatsApp messages and templates, run workflows and read reports. Every call needs a valid key or token.
### Authentication
- **API key** (`sc_live_...`): send either `X-API-Key: <key>` or `Authorization: Bearer <key>`. Made in Settings > API Keys. These keys have full access (`*`). Scoped keys are made from code that passes an abilities list.
- **JWT**: `POST /api/auth/login` with JSON `{email, password}`. Returns a token and `expires_in` (86,400 seconds by default). A JWT must carry a tenant claim, or it is rejected.
- **OAuth 2.1** (URL-based MCP clients such as ChatGPT): discovery at `/.well-known/oauth-protected-resource`, `/.well-known/oauth-authorization-server`, `/.well-known/openid-configuration`; `POST /oauth/register`, `GET or POST /oauth/authorize`, `POST /oauth/token`.
- Send the key with every request. Never put keys in URLs.
- CORS: allowed headers `X-API-Key`, `Authorization`, `Content-Type`, `Accept`; methods GET, POST, PUT, DELETE, OPTIONS; any origin.
### Response format
- Success: `{"status":"success","message":"Success","data":{...}}`.
- Error: `{"status":"error","message":"...","data":{},"errors":[...]}`. Validation errors use the same shape with the field errors.
- Upsert returns HTTP 201 when a contact is created and 200 when it is updated. Other create endpoints: not verified.
### Rate limits and errors
| HTTP | When | Message (examples) |
|---|---|---|
| 401 | No key, bad key, expired JWT, or JWT without tenant | "Missing API authentication. Provide X-API-Key header or Authorization: Bearer token." / "Invalid or expired API token / JWT." |
| 403 | Scoped key lacks the ability, or the endpoint is not in its scope, or the role lacks the permission | "Forbidden: This API token is not scoped for this endpoint." / "Forbidden: This API token lacks the required ability [name]." |
| 429 | More than 60 requests per minute for one token and IP. Also 20 failed key lookups per minute for one IP. | Retry-After: 60 |
| 422 | Validation failed | "Validation failed" with `errors` |
- Scoped keys are denied on any v1 endpoint that has no ability mapping (deny by default). `/health` is always allowed.
- Pagination (contacts search): `page` and `per_page` (5 to 100, default 25).
### Scoped key abilities (colon names)
| Ability | Covers |
|---|---|
| `contacts:read` / `contacts:write` | GET and POST/PUT/DELETE on contacts (`/consent` and upsert use write) |
| `messages:read` / `messages:send` | `GET /messages`, status; send-text, send-template, send-media |
| `templates:read` / `templates:write` | List and show templates; create (submit to Meta) |
| `campaigns:read` / `campaigns:write` | Campaign list and show; create and actions |
| `automations:read` / `automations:write` / `automations:trigger` | Workflow read; create, update, duplicate, toggle; trigger |
| `files:read` / `files:write` | Files list; upload and delete |
| `knowledge:read` / `knowledge:write` | Knowledge base |
| `voice:read` / `voice:write` | Voice ordering endpoints |
| `email_identities:read` / `email_identities:write` | Email sending identities |
| `social:read` / `social:write` | Social accounts, library, posts, plans, publishing |
| `reports:read` | Reports summary |
| `ads:read` / `ads:write` | Ads list and pause |
| `account:read` | Account info |
- The MCP endpoint (`/api/v1/mcp`) has no ability mapping, so a scoped key is denied there. Full keys can use it.
- Role permission check (for JWT and full-key owners), by path: contacts -> `contacts.view` / `contacts.create` / `contacts.edit`; messages -> `chat.view` / `chat.send`; reports -> `reports.view`; ads -> `ads.view` / `ads.activate`; campaigns -> `campaigns.view` / `campaigns.create` / `campaigns.start`; templates -> `templates.view` / `templates.create`; automations -> `automations.view` / `automations.create` / `automations.edit`; files -> `chat.view` / `chat.send`; knowledge-base and voice -> `ai.use`; email identities -> `emails.view` / `emails.send`; social -> `social.view` / `social.create`.

### Endpoints (v1, all need apiAuth)
Purposes marked in the API docs come from `DocsController`. Others are taken from the route name and are not verified against a controller.

| Method | Path | Purpose |
|---|---|---|
| POST | `/api/v1/contacts/upsert` | Create or update a customer with name, email, tags and attributes. New contacts are opted in unless `opt_in` is false. |
| POST | `/api/v1/contacts/{idOrPhone}/consent` | Record WhatsApp opt-in or opt-out for a contact. |
| GET | `/api/v1/contacts/search` | Search contacts by name, phone or email, with paging (`q`, `page`, `per_page`). |
| GET | `/api/v1/contacts/tags` | List tags with contact counts (use the ids as `tag_ids` in campaigns). |
| GET | `/api/v1/contacts/{idOrPhone}` | Show one contact. |
| POST | `/api/v1/messages/send-text` | Send a text message (inside the 24-hour window only). |
| POST | `/api/v1/messages/send-template` | Send an approved template (works outside the 24-hour window). Body variables supported. |
| POST | `/api/v1/messages/send-media` | Send an image, video, audio or document with optional caption. |
| GET | `/api/v1/messages` | Latest messages for one phone number (`phone`, `limit`), oldest first, with status and 24-hour window flag. |
| GET | `/api/v1/messages/{idOrWamid}/status` | Delivery and read status of one message. |
| GET | `/api/v1/templates` | List templates (filters such as `status=APPROVED`, paging). |
| POST | `/api/v1/templates` | Submit a new template to Meta for review (status PENDING). Same checks as the Templates screen. |
| GET | `/api/v1/templates/{name}` | Show one template and its variable schema. |
| GET | `/api/v1/campaigns` | Recent campaigns with status and counts. |
| POST | `/api/v1/campaigns` | Create a draft from an approved template and an audience. Sends nothing. |
| GET | `/api/v1/campaigns/{id}` | One campaign with sent, delivered, read, failed and reply counts. |
| POST | `/api/v1/campaigns/{id}/start` | Start a campaign. First call returns the audience (HTTP 409); repeat with `confirm: true` to send. |
| POST | `/api/v1/campaigns/{id}/schedule` | Schedule a campaign. Needs `scheduled_at` (YYYY-MM-DD HH:MM). Same confirm step. |
| POST | `/api/v1/campaigns/{id}/pause` | Pause a campaign. |
| POST | `/api/v1/campaigns/{id}/resume` | Resume a campaign. |
| POST | `/api/v1/campaigns/{id}/cancel` | Cancel a campaign. |
| POST | `/api/v1/automations/trigger` | Trigger workflows by custom event (for example `order_placed`, `new_lead`, `payment_success`). |
| GET | `/api/v1/automations/schema` | Trigger, condition and action schema for workflows. |
| POST | `/api/v1/automations/validate` | Validate a workflow graph without saving. |
| GET | `/api/v1/automations/agents` | Agents that can be assigned in workflows. |
| GET | `/api/v1/automations` | List workflows (`?all=1` includes inactive). |
| POST | `/api/v1/automations` | Create a workflow. It stays off until activated. `flow_graph` is `{nodes, edges}`. |
| GET | `/api/v1/automations/{id}` | One workflow with its graph and rules. |
| POST | `/api/v1/automations/{id}` | Update name, trigger, priority, active flag and/or graph. |
| POST | `/api/v1/automations/{id}/duplicate` | Copy a workflow with its rules (the copy stays off). |
| POST | `/api/v1/automations/{id}/toggle` | Turn a workflow on or off (`is_active`). |
| GET | `/api/v1/voice/menu` | Menu from ElintOm POS for voice ordering. |
| POST | `/api/v1/voice/customer` | Look up a caller in ElintOm. |
| POST | `/api/v1/voice/order` | Place a voice order in ElintOm. |
| GET | `/api/v1/files` | List uploaded files. |
| POST | `/api/v1/files` | Upload a file for use in messages and workflows. |
| POST | `/api/v1/files/{sha40.ext}/delete` | Delete an uploaded file (by its stored name). |
| GET | `/api/v1/knowledge-base` | List knowledge base entries. |
| POST | `/api/v1/knowledge-base` | Create a knowledge base entry. |
| POST | `/api/v1/knowledge-base/{id}` | Update a knowledge base entry. |
| POST | `/api/v1/email/identities` | Start setup of a sending domain on Amazon SES (returns DNS records). |
| GET | `/api/v1/email/identities` | List sending domains and their status. |
| GET | `/api/v1/email/identities/{domain}` | Re-check one domain's verification and return its records. |
| GET | `/api/v1/email/identities/{domain}/dns-records` | DKIM, SPF, MAIL FROM and DMARC records with live DNS check (`refresh=0` skips the lookup). |
| GET | `/api/v1/social/accounts` | Connected social accounts with ids. |
| GET | `/api/v1/social/library` | Photos and videos available to post. |
| GET | `/api/v1/social/posts` | Scheduled and published post targets between two dates. |
| POST | `/api/v1/social/media` | Add a JPEG or PNG (max 10 MB) by base64 or public https URL. Returns `asset_id`. |
| POST | `/api/v1/social/ai/image` | AI makes a picture and adds it to the library. Returns `asset_id`. |
| POST | `/api/v1/social/ai/captions` | Caption ideas for a topic with the configured AI. |
| POST | `/api/v1/social/publish` | Post a picture now or at `when` (YYYY-MM-DD HH:MM) to accounts. Default in 2 minutes. |
| POST | `/api/v1/social/schedule` | Schedule library photos or videos on accounts (local HH:MM times). |
| POST | `/api/v1/social/text-post` | Schedule a text-only post (Facebook, LinkedIn, WhatsApp broadcast; not Instagram or YouTube). |
| POST | `/api/v1/social/targets/{id}/cancel` | Cancel one scheduled post target. |
| POST | `/api/v1/social/targets/{id}/retry` | Retry one post target. |
| POST | `/api/v1/social/targets/{id}/reschedule` | Move one post target (body `{when}`). |
| POST | `/api/v1/social/targets/{id}/delete` | Delete one post target. |
| POST | `/api/v1/social/plans` | AI writes a multi-day plan (nothing is posted). |
| GET | `/api/v1/social/plans/{id}` | Show a plan and its items. |
| POST | `/api/v1/social/plans/items/{id}/image` | Add an image to a plan item. |
| POST | `/api/v1/social/plans/{id}/approve` | Approve a plan (needs `confirm`). |
| GET | `/api/v1/reports/summary` | Message and campaign totals and rates (default: this month; `from`, `to`). |
| GET | `/api/v1/ads` | Ad campaigns with status, spend and chats. |
| POST | `/api/v1/ads/{id}/pause` | Pause an ad campaign. Launching ads stays in the app. |
| POST | `/api/v1/mcp` | MCP JSON-RPC 2.0 endpoint (`initialize`, `tools/list`, `tools/call`). Bearer key or X-API-Key, or OAuth. |
| GET | `/api/v1/mcp` | MCP stream endpoint. |
| GET | `/api/v1/account` | Token abilities, role, and WhatsApp Business Account status. |
| GET | `/api/v1/health` | Liveness check (no scope needed). |

### Public API routes (no key)
| Method | Path | Purpose |
|---|---|---|
| GET | `/api/docs` | Interactive developer documentation page. |
| GET | `/api/v1/spec` | Machine-readable API spec (JSON). |
| GET | `/api/v1/postman` | Postman collection download. |
| OPTIONS | `/api/v1/*` | CORS preflight. |
| POST | `/api/auth/login` | Get a JWT with email and password (rate limit 10 per 60 s). |
| POST | `/api/webhooks` | Optional API webhook receiver (signature checked inside). |

### Legacy `/api` routes (apiAuth, role permission per route)
| Method | Path | Permission |
|---|---|---|
| GET | `/api/auth/me` | signed in |
| GET, POST | `/api/contacts` | `contacts.view` / `contacts.create` |
| POST | `/api/contacts/upsert`, `/api/contacts/bulk-upsert` | `contacts.create` |
| GET, PUT, DELETE | `/api/contacts/{id}` | `contacts.view` / `contacts.edit` / `contacts.delete` |
| GET, POST | `/api/customer-groups` | `contacts.view` / `contacts.create` |
| GET, PUT, DELETE | `/api/customer-groups/{id}` | view / edit / delete |
| POST | `/api/customer-groups/{id}/contacts` | `contacts.create` |
| DELETE | `/api/customer-groups/{id}/contacts/{contactId}` | `contacts.edit` |
| GET, POST | `/api/campaigns` | `campaigns.view` / `campaigns.create` |
| GET | `/api/campaigns/email/{id}`, `/api/campaigns/{id}` | `campaigns.view` |
| POST | `/api/campaigns/{id}/pause`, `/resume` | `campaigns.edit` |
| GET | `/api/messages` | `chat.view` |
| POST | `/api/messages/send`, `/text`, `/template` | `chat.send` |
| GET | `/api/templates` | `templates.view` |
| POST | `/api/templates/sync` | `templates.sync` |
| GET | `/api/whatsapp/templates`, `/api/whatsapp/templates/{status}` | `templates.view` |
| POST | `/api/whatsapp/templates/sync`, `/api/whatsapp/templates/{name}/sync` | `templates.sync` |
| POST | `/api/whatsapp/templates/{id}/send-test` | `chat.send` |
| GET | `/api/reports/stats` | `reports.view` |

### Step by step
**Task: Send a template message from your system**
1. Create a key in Settings > API Keys. Copy it once.
2. Call `GET /api/v1/templates?status=APPROVED` to find the template name and variables.
3. Call `POST /api/v1/messages/send-template` with the phone, template name, language and variables, using `X-API-Key`.
4. Check the result with `GET /api/v1/messages/{wamid}/status`.

**Task: Add a contact**
1. Call `POST /api/v1/contacts/upsert` with name, phone and email.
2. Use `POST /api/v1/contacts/{phone}/consent` to record consent if the contact did not opt in.
### Rules and limits
- Text messages only inside the customer's 24-hour window. Templates work any time.
- Campaign start and schedule send real messages. The first call returns the audience. The second call with `confirm: true` sends.
- Upsert: up to 50 custom attribute keys and 20 tags per contact.
- The full key is shown once when created (Settings > API Keys). Storage format not verified.
- Each key counts calls for 30 days (Settings > API Keys).
- Outgoing sends use the wallet. Wallet rules apply (see Wallet).
- Customer Sync on an API key sends contacts added through it to ElintOm.
### If something goes wrong
- 401 with "Invalid or expired API token / JWT.": key revoked or mistyped. Create a new key.
- 401 with "This is not an API key of this app...": you used the WhatsApp provider key. Use a key from Settings > API Keys.
- 403 "not scoped" or "lacks the required ability": use a key with that ability, or a full key.
- 429: slow down (60 per minute per token and IP).
- Send fails with the wallet message (spending limit or balance): see Wallet.

## API > API docs (`/api/docs`)
> **Pre-requisites**
> - None (public page). Use it with a key from Settings > API Keys.
**Where:** `/api/docs` | **Permission:** public | **Controller:** `Api\V1\DocsController::index` (spec: `spec`, Postman: `postman`)
Developer guide with the endpoint list, examples and the authentication headers.
### What you see on the screen
- Overview: service name and description (WhatsApp automation, CRM and template messaging API).
- Authentication box: `X-API-Key` header or `Authorization: Bearer` (example key prefix `sc_live_`).
- Endpoint cards with method, path, purpose and example request.
### Buttons and actions
| Control | What it does | Route / permission |
|---|---|---|
| Open page | Shows the docs. | `GET /api/docs` / public |
| Download spec | Opens the JSON spec. | `GET /api/v1/spec` / public |
| Download Postman | Downloads the Postman collection. | `GET /api/v1/postman` / public |
### Rules and limits
- The docs page does not call the API. Test calls need your own key.
### If something goes wrong
- Examples return 401: add the key in the header.

## System > Background workers (spark commands and schedule)
> **Pre-requisites**
> - Cron (Linux) or Task Scheduler (Windows) runs the commands from the project folder with the PHP binary Apache uses.
> - Workers need a client database. Set `database.tenant` in `.env` for one client, or run the command once per tenant. Most commands loop over all active clients when no `-tenant` option is given.
> - Never run `php spark migrate -g master`.
**Where:** server cron / Task Scheduler (no screen) | **Permission:** none | **Commands:** see the table
Background jobs keep messages, campaigns, automations, reports and cleanup running. Without them, queued messages stay pending.
### What you see on the screen
- Nothing in the app. Check status in the Queue screen (Queued, Processing, Failed) and in `writable/logs/`.
### Commands and schedule
| Command | What it does | Schedule (from project docs) |
|---|---|---|
| `php spark queue:process` | Sends the next batch of pending WhatsApp queue items. | Every minute |
| `php spark queue:retry` | Re-queues failed WhatsApp queue items for another try. | Every minute (CLAUDE.md) or every 5 minutes (CRON_SETUP.md) |
| `php spark campaigns:process` | Starts due scheduled campaigns and processes their queued messages. | Every minute |
| `php spark automations:process` | Runs delayed workflow resumes, birthdays and due sequence steps. | Every minute |
| `php spark social:publish` | Publishes due scheduled social posts for every client (command description: Facebook, Instagram). The browser also triggers it about once a minute while the app is open (per CLAUDE.md). | Every minute |
| `php spark stats:refresh` | Recomputes cached client numbers for the All clients page. | Every 5 minutes |
| `php spark inbox:sla-check` | Alerts on chats that waited longer than the first-response target. | Every 5 minutes |
| `php spark payments:reconcile` | Credits wallets for Mswipe payment links that were paid but not returned. | Every 10 minutes |
| `php spark webhooks:deliver` | Sends queued outgoing webhook calls. | Every 10 minutes |
| `php spark whatsapp:quality-check` | Refreshes each client's WhatsApp quality rating and messaging limit; alerts on changes. | Every 30 minutes |
| `php spark ads:sync` | Syncs live ad campaign status and daily spend and chats from Meta; alerts on rejected ads and spend near the limit (test-mode campaigns skipped). | Every 30 minutes |
| `php spark ads:insights-sync` | Stores daily spend, clicks and leads per ad from Meta Insights (Lead cost report, ad rules). | Every 6 hours |
| `php spark ads:rules` | Checks the alert rules of Ads > Rules against the numbers stored by `ads:insights-sync` and sends the alerts. Never changes an ad. Without this cron no rule alert is sent. | Every hour |
| `php spark templates:sync` | Refreshes message templates from the active provider. | Daily |
| `php spark logs:cleanup [days]` | Deletes old activity, webhook and rate-limit rows. Default 30 days. | Daily (CRON_SETUP: 03:20) |
| `php spark files:cleanup [-days n] [-tenant key]` | Deletes old API-uploaded files that nothing uses. Default 90 days. | Daily |
| `php spark wallet:settle [-tenant key]` | Refunds wallet charges for messages not delivered within 30 days (all active clients by default). | Daily (docs: 02:00) |
| `php spark carts:remind [-tenant key]` | Queues due abandoned-cart reminders (WooCommerce, Shopify). | Not listed in CLAUDE.md or CRON_SETUP.md. Schedule not verified; run every few minutes if cart reminders are used. |
| `php spark app:test-email` | Manual test of the active email provider. | Manual only |

Notes:
- Diagnostics and one-off tools (for example `schema:repair`, `permissions:audit`, `functional:smoke`, `templates:sync` variants, `workflow:test`, `whatsapp:data-health`) are for developers. Run them only when a developer asks. List all with `php spark list`.
- Windows Task Scheduler: one task per command, action "Start a program", program `C:\xampp\php\php.exe` (or your WAMP PHP), arguments like `spark queue:process`, start in the project folder.

### Example crontab (Linux)
```
* * * * * cd /path/to/sateri_connect && php spark queue:process >> writable/logs/cron-queue.log 2>&1
* * * * * cd /path/to/sateri_connect && php spark campaigns:process >> writable/logs/cron-campaigns.log 2>&1
* * * * * cd /path/to/sateri_connect && php spark automations:process >> writable/logs/cron-automations.log 2>&1
* * * * * cd /path/to/sateri_connect && php spark queue:retry >> writable/logs/cron-retry.log 2>&1
*/5 * * * * cd /path/to/sateri_connect && php spark stats:refresh
*/10 * * * * cd /path/to/sateri_connect && php spark payments:reconcile
0 2 * * * cd /path/to/sateri_connect && php spark wallet:settle
15 3 * * * cd /path/to/sateri_connect && php spark templates:sync
20 3 * * * cd /path/to/sateri_connect && php spark logs:cleanup 30
```
### Rules and limits
- Keep one worker of each kind running at a time. Use `flock` on Linux if a job can overlap (see CRON_SETUP.md).
- Workers write to `writable/logs/`.
- Verification: run `php spark list` and `php spark queue:process` once by hand.
### If something goes wrong
- Messages stay Pending: `queue:process` is not running, or the wallet is off or out of balance.
- Campaigns do not start: `campaigns:process` is not running.
- Scheduled posts do not publish: `social:publish` is not running and the app is closed.
- Reports look stale: `stats:refresh` is not running (All clients page only).
- Cart reminders do not send: `carts:remind` is not scheduled.

# PART N - Platform Admin console (super admin)

The Platform console is at `/platform`. Only super admins use it. It creates and manages client workspaces, wallets, rates, payments and branding. Clients never see these screens.

## Platform > Dashboard
> **Pre-requisites**
> - Signed in as a platform super admin at `/login?tenant=_platform`.
> - Master database `sateri_master` is ready (`php spark tenant:ensure-master --create-db`).
> - At least one active client. With no clients every number shows 0.

**Where:** `/platform/clients` | **Controller:** `PlatformClients::index`

This is the first page after a super admin signs in. It shows fleet-wide totals and charts for every client you can see. It has no buttons. Use the sidebar to act on a client.

### What you see on the screen
- **WhatsApp KPI strip:** Clients (with the count of healthy and "setup" clients), Contacts, WhatsApp sent (with delivery %), Failed (with fail %), Open chats (with the queue count), Meta ready (clients with WhatsApp connected / all clients).
- **Email section:** Emails sent (with failed count), Opens (open %), Clicks (tracked link clicks), Bounces (bounce %), Unsubscribed (active opt-outs), Email ready (clients with provider and sender ready / all clients).
- **Analytics section, four charts:**
  - Message trends: sent, delivered, failed and replies per day, last 14 days, all clients added together.
  - Fleet health: doughnut of Healthy, Needs setup and Offline.
  - Contacts by client: bars for contacts, WhatsApp sent and emails sent for each client.
  - Delivery mix: delivered, failed and other sent.
- The charts use Chart.js from the jsDelivr CDN. If the CDN is blocked, the charts stay empty and the KPI numbers still show.

### Buttons and actions
This page has no buttons, forms or links that change data.

| Control | What it does | Route |
|---|---|---|
| (none) | Read-only page. Charts and KPIs only. | - |

### Step by step
1. Sign in at `/login?tenant=_platform` with a super admin email and password. You land here.
2. Read the KPI strips to see overall health.
3. Check Fleet health. A client is "Needs setup" when neither WhatsApp nor email is ready. A client is "Offline" when its database could not be read.
4. To act on a client, open **All clients** from the sidebar.

### Rules and limits
- Health (from `PlatformStatsService::clientSnapshot`):
  - Healthy: WhatsApp ready AND email ready.
  - Also counted as healthy: only WhatsApp ready ("WhatsApp only"), or only email ready ("Email only").
  - Needs channel setup: neither channel ready.
  - Offline: the client database could not be connected or read.
- WhatsApp ready means: External provider with an API key, or Meta provider with a phone number ID and an access token.
- Email ready means: email is configured AND (a sender is verified OR the provider is not SES).
- Dashboard totals are calculated live on every page load, one client database after another. They are not cached, so the page can be slow with many clients. All clients uses the cache instead.
- A non-main super admin sees only clients they own. The main super admin sees every client.
- Background tick: while any platform page is open, the browser calls `platform/sync/tick` about every 50 seconds. It sends due cart-recovery reminders for your clients (`PlatformSync::tick`, up to 20 per client per run).
- There is no "Create client" button on this page. Use All clients.

### If something goes wrong
- All numbers are 0: no clients exist, or every client database is unreachable (Offline clients count as 0).
- Page loads slowly: totals are live (see Rules). Use All clients for quick daily checks.
- Charts are blank: there were no messages in the last 14 days, or Chart.js did not load from the CDN.
- Health looks wrong for one client: open its deep view to see the setup checklist, or refresh All clients.

## Platform > All clients
> **Pre-requisites**
> - Signed in as a platform super admin. A non-main admin sees only clients they own.
> - For Add money: the client must have a wallet row. Wallet data comes from the client database.
> - For Open workspace: the client must have a login email saved and an existing admin user with that email.

**Where:** `/platform/clients/all` | **Controller:** `PlatformClients::all`

The client list. Search, filter, sort and page through every client. Each row has quick actions: add money, deep view, settings and open workspace.

### What you see on the screen
- **Header note:** "Updated N min ago" (age of the oldest cached row) when figures exist.
- **Empty state:** if no clients exist, a "No clients yet" box with a Create client button.
- **KPI strip:** Clients (total), Healthy, Needs setup, Wallet on (x / total), and Wallet balance (all) in the base currency. A note shows which clients were left out of the balance total because they have no exchange rate.
- **Toolbar:** search box (placeholder "Search client, key, database or country"), Search button, and filter dropdowns:
  - Health: All, Healthy, Needs setup, Offline (each with a count).
  - Wallet: All, Wallet on, Wallet off, Funded, Low balance, Empty.
  - WhatsApp: All, Connected, Not connected.
  - Email: All, Ready, Not ready.
  - Activity: All, Sending messages, No messages sent, Has failed messages, Has open chats.
  - Country: All, Country not set, and every country that is in use.
- **Filtered by** tags: one removable tag per active filter or search, plus "Clear all".
- **Results strip:** "Showing a-b of n" or "No matches".
- **Table columns:**
  - Client: avatar, name (links to deep view), client key and database name, and a country pill with the wallet currency. "Country not set" appears as a warning pill.
  - Health: health badge and any error text.
  - Users, Contacts, WA sent, WA failed, Chats, Emails: counts from the cache.
  - Wallet: balance with On/Off state. Low or empty balances turn red.
  - Channels: WhatsApp badge (ready / setup, or "External" for the External provider) and Email badge (ready / setup).
  - Actions: four icon buttons and the add money icon (see below).
- **Footer:** Rows dropdown (10, 25, 50, 100; default 10) and page numbers with previous and next.
- **Add money dialog:** shows client name, balance and currency, amount, quick amounts (500, 1,000, 5,000, 10,000), optional note, Cancel and Add to wallet.

### Buttons and actions
| Control | What it does | Route |
|---|---|---|
| Refresh | Recomputes the cached stats for every client you can see. Shows "Refreshed N clients." | POST `/platform/clients/refresh-stats` |
| Wallet report | Opens the cross-client wallet report | GET `/platform/wallet-report` |
| Create client | Opens the create form | GET `/platform/clients/create` |
| Search | Applies the search text (`q`) | GET `/platform/clients/all` |
| Health / Wallet / WhatsApp / Email / Activity / Country dropdowns | Each one applies its filter on change | GET `/platform/clients/all` |
| Filter tag (x) | Removes that one filter or search | GET `/platform/clients/all` |
| Clear all | Removes every filter and search | GET `/platform/clients/all` |
| Sortable column headers | Sort by Client, Health, Users, Contacts, WA sent, WA failed, Chats, Emails or Wallet. Click again to reverse. | GET `/platform/clients/all` |
| Rows dropdown | Changes rows per page (10, 25, 50, 100) | GET `/platform/clients/all` |
| Page numbers, previous, next | Moves between pages | GET `/platform/clients/all` |
| Client name | Opens the client deep view | GET `/platform/clients/<key>` |
| "Country not set" pill | Opens the deep view, where the country is chosen | GET `/platform/clients/<key>` |
| Wallet amount (link) | Opens the client wallet page | GET `/platform/clients/<key>/wallet` |
| + (Add money icon) | Opens the Add money dialog for that client | (dialog) |
| Add to wallet (dialog) | Credits the wallet with the amount and note. Returns to this list. | POST `/platform/clients/<key>/wallet` (action=credit, back=list) |
| Cancel / close (x) in dialog | Closes the dialog without saving | none |
| Deep view (chart icon) | Opens the client deep view | GET `/platform/clients/<key>` |
| Settings (gear icon) | Opens the client settings | GET `/platform/clients/<key>/settings` |
| Open workspace (arrow icon) | Enters the client workspace as its admin (see Sign-in screen) | POST `/platform/clients/<key>/enter` |

### Step by step
**Task: Find a client**
1. Type part of the name, key, database name or country in Search, then press Search. Or choose filters.
2. Click a column header to sort. Click it again to reverse.
3. Use Clear all to go back to the full list.

**Task: Add money to a client wallet**
1. Click the + icon on the client row.
2. Enter an amount (minimum 0.01) or click a quick amount. Optionally add a note (for example a UPI reference, up to 255 characters).
3. Click Add to wallet. The list reloads and the new balance shows.

**Task: Refresh the numbers**
1. Click Refresh.
2. Wait for "Refreshed N clients." Figures now match the database.

**Task: Open a client workspace**
1. Click the arrow icon on the client row.
2. You land on `/dashboard` as the client's first admin. See the Sign-in screen for how this works.

### Rules and limits
- Figures come from the stats cache (`tenant_stats_cache`). Each page view refreshes up to 20 clients whose cache is older than 300 seconds. Cron `php spark stats:refresh` runs every 5 minutes.
- Search matches the client name, key, database name, country code and country name.
- The Wallet column sorts by balance converted to the base currency.
- Add money amount: 0.01 to 10,000,000. Default note when empty: "Recharge by platform admin".
- After a credit, if the wallet is on, messages that failed for low balance are sent again. The success message says how many.
- Every wallet change is written to the activity log (action "update", module "platform").
- Open workspace needs a login email in the client's login index and an existing user with that email. Otherwise it fails (see below). It is written to the activity log with action "impersonate".
- Clients you do not own return "Client not found." (not visible in the list).

### If something goes wrong
- "No login email set for this client. Save login details first." - open the deep view, Access and limits, and save a client login.
- "Client admin user missing." - the login email in the index does not match any user in the client database. Fix the login on the deep view.
- "Cannot connect to client DB." - the client database cannot be reached. Check the client's database settings and that MySQL is running.
- Health shows Offline with "Could not read this client database." - check the client database connection and its tables (see Settings and Branding > Database health).
- Numbers look old: click Refresh.
- Wallet total says "Excludes X (no exchange rate)": add the currency's exchange rate on WhatsApp rates.

## Platform > Create client
> **Pre-requisites**
> - Signed in as a platform super admin.
> - Master database is ready. Otherwise the save fails with "Master DB not ready. Run: php spark tenant:ensure-master --create-db".
> - A MySQL server is reachable. The MySQL user needs CREATE privileges unless the database already exists.

**Where:** `/platform/clients/create` (form posts to `/platform/clients`) | **Controller:** `PlatformClients::create` (form save: `PlatformClients::store`)

Creates a new client workspace in one step: its own MySQL database, the first admin login, and routing in the master database.

### What you see on the screen
- **Header:** Dashboard back link, title "Create client", Cancel button and Create client button.
- **Card "Client and admin":**
  - Client key (required). Placeholder shop2. Helper text: a-z, 0-9, _ and -.
  - Display name (required). Placeholder "Shop 2".
  - Admin name. Default "Admin".
  - Country and mobile number (required). A country dropdown (Main markets first, then Other countries; default India +91) and a mobile number field. Enter the number without the country code.
  - Admin email (required).
  - Admin password (required). Show/hide button and a generate button. Helper text: at least 8 characters.
  - Helper line under the country: "Wallet currency: <code>. The starting timezone is set from the country." It updates when you change the country.
- **Card "Database" (collapsed, "Advanced"):** MySQL database (placeholder sateri_shop2), DB host (default localhost), DB user (default root), DB password, Port (default 3306).

### Buttons and actions
| Control | What it does | Route |
|---|---|---|
| Cancel | Goes back to the dashboard without saving | GET `/platform/clients` |
| Create client | Validates and creates the client | POST `/platform/clients` |
| Show or hide password (eye) | Toggles the password field between hidden and visible | none |
| Generate strong password (wand) | Fills a random 14-character password (letters, digits and !@#$%) and shows it | none |
| Database (Advanced) summary | Opens or closes the database fields | none |
| Dashboard (back link) | Returns to the dashboard | GET `/platform/clients` |

### Step by step
1. Open All clients and click Create client (or open `/platform/clients/create`).
2. Enter the client key, display name and admin name.
3. Choose the country, then enter the admin mobile number without the country code. The form checks the digit count and starting digits for that country.
4. Enter the admin email and a password of at least 8 characters. Use the generator if you like. Copy the password now: the page does not show it again after the client is created.
5. Optional: open Advanced to change the database name. Host, user, password and port are editable only for the main super admin.
6. Click Create client. On success you land on the client deep view with "Client created." and the login email.

**Task: What gets created**
- A MySQL database, created with utf8mb4 (unless skipped in the CLI).
- A master record in `tenants` for this client. The database password is stored encrypted.
- The full client schema: migrations and the seeder run on the new database.
- The first admin user with the super-admin role (falls back to admin), active and email verified, with the mobile number.
- A login index row so this email signs in to this client.
- The app name set to the display name.
- The wallet currency set from the country, and the timezone set from the country.
- The creating super admin becomes the client owner.

### Rules and limits
- Client key: 2 to 63 characters, lowercase letters, digits, `_` and `-`, must start with a letter or digit. Uppercase input is lowercased. The key must not already exist.
- Database name: letters, digits and underscore only, maximum 64 characters. Default is `sateri_` plus the key, with `-` changed to `_`.
- Reserved database names (refused): the master database name, mysql, information_schema, performance_schema and sys.
- A database name already used by another client is refused.
- If a database with the chosen name exists but no client uses it, it is reused (CREATE DATABASE IF NOT EXISTS), and migrations and seeding run on it.
- DB host: letters, digits, dot, underscore and hyphen, up to 255 characters. Port: 1 to 65535.
- Non-main super admins: host, user, password and port are replaced by the server's own master database account from config. Only the main super admin can use a custom MySQL server.
- Country is required. "Other" and unknown countries are refused.
- Admin mobile: checked per country (digit count and allowed starting digits). Saved with the country code.
- Admin email: must be a valid email and must not already be used by another client's login (email is unique across all clients).
- Admin password: the browser requires at least 8 characters. Known gap: the server does not check length here. An empty password makes the server generate a random one that is not shown anywhere.
- Steps, in order: create database, save master record, connect, migrate and seed, create admin user, save login index, set app name, set wallet currency and timezone.
- Failure rules: if the connection, migration or admin-user step fails, the master record is removed so you can retry with the same key. The created MySQL database is NOT dropped.
- The CLI version (`tenant:provision`) has no country option (default 91, India), no mobile number, and no owner. A CLI client is visible only to the main super admin until an owner is assigned on its deep view.

### If something goes wrong
- "Invalid client key" (message starts with this) - use 2 to 63 characters: letters, numbers, `_` and `-`.
- "Client key already exists." - pick another key.
- "Master DB not ready. Run: php spark tenant:ensure-master --create-db" - run the command (see the Sign-in screen).
- "Choose the client's country." - select a country other than Other.
- "Enter the mobile number." or "Enter a valid mobile number for <country> ..." - fix the number for that country.
- "A valid admin email is required." - enter a valid email.
- "Admin email is already used by another client." - use a different admin email.
- "Database name may only contain letters, numbers and underscores (max 64)." - fix the database name.
- "That database name is reserved." - choose another name.
- "That database is already used by another client." - choose another database name.
- "Invalid database port. MySQL normally uses 3306." / "Invalid database host." - fix the Advanced fields.
- "Cannot reach the MySQL server at HOST:PORT. Check that MySQL is running and that the host and port are correct." - MySQL is down or the host or port is wrong.
- "MySQL rejected the database username or password." - fix the DB user or password.
- "That MySQL user is not allowed to create or use this database. Use an account with CREATE privileges." - use a user with CREATE rights.
- "The database was created but the app could not connect to it with the given details. Nothing was saved..." - check the credentials and retry.
- "Could not set up the client database tables. Nothing was saved; see the application log..." - read the application log for the migration error.
- "Could not create the client admin login. Nothing was saved..." - check the admin email and password, then retry.
- After a failed attempt the MySQL database may still exist. That is safe: the next attempt reuses it.

## Platform > Client deep view
> **Pre-requisites**
> - The client is owned by you, or you are the main super admin.
> - For live numbers: the client database is reachable. If not, numbers show 0 and health shows Offline.
> - Owner assignment and the Super admin owner card: main super admin only.

**Where:** `/platform/clients/<key>` | **Controller:** `PlatformClients::show` (saves: `saveMeta`, `saveLogin`, `saveLimits`, `saveOwner`, `saveCountry`, `enter`)

One client in detail: setup checklist, channel status, 14-day charts, the Meta settings, the client login, user and role limits, country and owner.

### What you see on the screen
- **Hero card:** avatar, client name, key and database name, health badge, and pills:
  - Country (or a "Country not set" link to the Wallet and country tab).
  - WhatsApp ready or setup.
  - Email ready or setup.
  - Wallet on or off.
- **Hero buttons:** Add money, Wallet, Report, Settings.
- **Six stat tiles:** Users (with active count), Contacts (with open chats), WhatsApp sent (with delivery %), WA failed (with fail %; red when above 0), Emails sent (with open %), Wallet balance (red when the wallet is on and empty).
- **Tabs:** Overview, WhatsApp, Email, Wallet and country, Access and limits. The active tab is kept in the URL hash (for example `#whatsapp`).
- **Overview tab:**
  - Setup progress: five checks (Country chosen; Admin login created; WhatsApp connected; Email sender verified; Wallet on with a balance). Each unfinished check has a Fix link that opens its tab.
  - Channels card: WhatsApp status, phone number ID, WA queue, Email status, email provider, senders verified.
  - WhatsApp, last 14 days: bar chart of sent per day.
  - Email, last 14 days: bar chart of emails per day.
- **WhatsApp tab:**
  - Results: Campaigns, Sent, Delivered, Read, Failed, Replies, Open chats, Queue, Delivery %, Fail %.
  - Last 14 days chart with 14-day totals (sent, failed, replies).
  - Recent campaigns table (name, status, created).
  - Meta / WhatsApp settings form (see Buttons).
- **Email tab:**
  - Results: Sent, Failed, Delivered, Opened, Clicked, Bounced, Complaints, Unsubscribed, Open %, Click %, Bounce %, Senders.
  - Notice when credentials are missing (link to client Email settings) or no verified sender.
  - Last 14 days chart with totals.
  - Recent email campaigns table (campaign, status, sent, failed, date).
  - Senders and domains table (identity, type, status badge).
- **Wallet and country tab:**
  - Wallet balance card with Add money, a link "Turn on/off, alerts and GST" (client wallet page) and a Transactions link (wallet report).
  - Country card: country, wallet currency, default timezone, and a "Change country" form. A warning appears if no country is set.
- **Access and limits tab:**
  - Client login form: admin name, admin email, country code, mobile number, new password.
  - Users and roles limit form: Max users, Max roles.
  - Super admin owner card (main super admin only): owner dropdown.

### Buttons and actions
| Control | What it does | Route |
|---|---|---|
| All clients (header) | Back to the list | GET `/platform/clients/all` |
| Open workspace (header) | Enters the client workspace as its admin | POST `/platform/clients/<key>/enter` |
| Add money (hero and Wallet tab) | Opens the Add money dialog | (dialog) |
| Add to wallet (dialog) | Credits the wallet, returns to this page | POST `/platform/clients/<key>/wallet` (action=credit, back=show) |
| Quick amount buttons (500, 1,000, 5,000, 10,000) | Fill the amount field | none |
| Wallet (hero) | Opens the client wallet page | GET `/platform/clients/<key>/wallet` |
| Report (hero) | Opens the wallet report filtered to this client | GET `/platform/wallet-report?tenant=<key>` |
| Settings (hero) | Opens the client settings | GET `/platform/clients/<key>/settings` |
| Tabs (Overview, WhatsApp, Email, Wallet and country, Access and limits) | Switch tab panels (no page load) | none |
| Fix (setup checklist) | Opens the tab that fixes that item | none |
| Transactions (Wallet tab) | Opens the wallet report filtered to this client | GET `/platform/wallet-report?tenant=<key>` |
| Turn on/off, alerts and GST (Wallet tab) | Opens the client wallet page | GET `/platform/clients/<key>/wallet` |
| Save Meta settings (WhatsApp tab) | Saves the Meta and WhatsApp fields | POST `/platform/clients/<key>/meta` |
| Save login (Access and limits) | Saves the client login email, mobile and optional new password | POST `/platform/clients/<key>/login` |
| Save limits (Access and limits) | Saves Max users and Max roles | POST `/platform/clients/<key>/limits` |
| Save owner (Access and limits, main only) | Assigns the client to another active super admin | POST `/platform/clients/<key>/owner` |
| Save (Wallet and country > Change country) | Saves the country and sets the wallet currency | POST `/platform/clients/<key>/country` |
| Email provider credentials link (Email tab) | Opens the client settings at the Email tab | GET `/platform/clients/<key>/settings#tabEmail` |

### Step by step
**Task: Save the WhatsApp Meta fields**
1. Open the WhatsApp tab.
2. Fill App ID, WABA ID, Phone number ID, Business ID and Webhook verify token. Leave Access token and App secret blank to keep the saved values.
3. Click Save Meta settings. The page reloads with "Meta settings saved for client."

**Task: Change the client login**
1. Open Access and limits.
2. Set the admin email. Set the mobile number if needed (leave it blank to keep the current one).
3. Type a new password only to change it. Leave it blank to keep it.
4. Click Save login.

**Task: Set the country**
1. Open Wallet and country.
2. Choose a country in "Change country" and click Save.
3. Check the message. It says the wallet currency, or the reason it could not change.

**Task: Set user and role limits**
1. Open Access and limits.
2. Enter Max users and Max roles (whole numbers of 1 or more), or leave them empty for no limit.
3. Click Save limits.

**Task: Move a client to another super admin (main only)**
1. Open Access and limits.
2. In Super admin owner, choose an active admin.
3. Click Save owner. That admin can now see and connect the client.

### Rules and limits
- Meta save: a blank or masked (contains a bullet dot character) Access token or App secret keeps the saved value. Fields left blank are saved as blank.
- Meta save sets the client's WhatsApp provider to Meta Cloud API. This happens every time you save the Meta fields here.
- A non-empty App name also renames the client in the master record.
- Login: the email must be valid and not used by another client (email is unique across clients). The mobile number is optional when editing. If given, it must match the selected country code. The new password is optional. A new admin user needs a password. Changing the email removes the old email from the login index.
- Browser check for the new password: at least 8 characters. The server only checks that a password is given when creating a new admin user. Length on the server is not checked in this code path.
- Limits: whole numbers of 1 or more, or empty for no limit. Existing users and roles stay when you lower a limit. The limit is checked when users and roles are created (the Users and Roles controllers use the same limit service; not traced in detail here).
- Country: must be a known country, not "Other". The country is saved first; then the wallet currency is set from the country's rate card.
- Known gap: when the wallet already has transactions or a balance, the country change converts the balance and limits at the exchange rate (the code uses convert-balance mode). The on-screen help text says the currency follows the country only while the wallet is unused. Check which behaviour is wanted.
- If no exchange rate exists for the change, the country is still saved, the currency is not changed, and the reason is shown after "Country saved." in a success message.
- Owner: only the main super admin. The new owner must be an active admin.
- Each save writes an activity log entry (action "update", module "platform").

### If something goes wrong
- "Client not found." - the client is inactive, or you do not own it.
- "Could not save the country." - master record update failed. Check the application log.
- "Choose a country." - the country is empty or Other.
- "Email already belongs to another client." - pick another login email.
- "The email field must contain a unique value." - another user in this client already has that email.
- "Password is required when creating a new admin user." - enter a password for a client that has no login yet.
- "Unable to connect to client database." - check the database connection of the client.
- "Enter a valid email address." - fix the email.
- "Only the main platform super admin can move a client." - ask the main super admin to change the owner.
- Stats show Offline with "Could not read this client database." - the client database cannot be read. Check the database settings and run Database health (Settings and Branding).
- "No login email set for this client. Save login details first." appears when you open the workspace. Save the login first.

## Platform > Client settings
> **Pre-requisites**
> - Signed in as a platform super admin who owns the client (or as the main super admin).
> - The client database is reachable.
> - Client users cannot open this page. They see "Settings are managed by your platform administrator."

**Where:** `/platform/clients/<key>/settings` | **Controller:** `PlatformClients::clientSettings` (actions go through `PlatformClients::clientSettingsAction` and the other `clientSettings*` methods, which call the `Settings` controller)

Edit everything a client would normally set in its own Settings screen. The platform admin edits it for the client.

### What you see on the screen
- **Header:** Save settings button (saves every section on the page at once).
- **Left menu tabs:** WhatsApp Provider, Go Live, Application, Email Provider, Webhooks, ElintOm POS, AI Bot and Copilot, Payment Links, Cart Reminders, Developer API Keys. (An Inbox Rules tab exists in the page but is hidden in the menu.)
- **WhatsApp Provider tab:**
  - Provider switch: External (Cheerio Direct API) or Meta Cloud API. Changing it saves at once.
  - External credentials: API key (masked), display phone, verify token, webhook secret. Buttons: Test External.
  - Meta app (for Embedded Signup): Embedded Signup config ID and app secret. The block can be hidden when the platform admin manages this client's WhatsApp connection ("WhatsApp is connected by the platform admin").
  - Manual credentials: access token, phone number ID, WABA ID, verify token, two-step PIN (6 digits), lead login config ID, Facebook Page ID, Instagram account ID, Page access token, switches for Instagram Inbox and Messenger Inbox. Buttons: Test Meta, Test Page Messaging.
- **Go Live tab:** checklist badges for credentials, API, production and template, with details text. Button: Refresh checklist.
- **Application tab:** app name, tagline, timezone, app email, app URL, logo and favicon upload with remove options, Powered-by name, URL and logo, WhatsApp quiet hours (start and end), marketing frequency cap (days), auto consent request switch.
- **Email Provider tab:** provider choice: SMTP, External Email API, Amazon SES. SMTP fields (host, port, user, password, encryption, from email, from name). External email campaign name. SES fields (access key, secret key, region, from email, from name, configuration set, SNS topic ARN, max send rate) and a copy button for the SES webhook URL. Button: Test Email Provider.
- **Webhooks tab:** Live Chat inbound webhook setup in three steps: Step 1 generate verify token; Step 2 public HTTPS base URL (save, or auto-detect); Step 3 test the callback. Copy buttons for the verify token and callback URL. Mode badge (Local or Live).
- **ElintOm POS tab:** enable switch, base URL, private key (masked). Buttons: Test and Save and sync now.
- **AI Bot and Copilot tab:** AI provider (Gemini), API key, model, business name, system prompt, handoff user, handoff message, human keywords, cooldown seconds, max consecutive replies. Buttons: Expand all, Collapse all, Test Connection. Accordion panels: Bot, Guard (anti-ban rules), AI Voice Agent (this client's voice settings: enabled switch, URL, API key, consent confirmed switch, use platform switch, max calls per hour; buttons Save and Test connection), Safety.
- **Payment Links tab:** Razorpay key ID and key secret for the client's customer payment links.
- **Cart Reminders tab:** settings (enabled switch, approved template, send after minutes, max reminders, gap hours, country code, assume opt-in, sync customers, customer opt-in). Save cart reminder settings. Cart table with Send now per row. Expand all and Collapse all. WooCommerce panel: delivery URL and secret, with Create new secret. Shopify panel: signing key with Save.
- **Developer API Keys tab:** key name box and Generate key button, list of keys with customer sync switch and Revoke, the one-time key result box with copy and close buttons, and MCP connect section (URL and JSON config copy buttons, download connector link).
- **Hidden tab (Inbox Rules and business hours):** the page contains business hours fields (bh_enabled, bh_away_message, per-day open, from and to) and inbox rules fields (ir_auto_assign, ir_agents, ir_sla_minutes, ir_csat_enabled, ir_csat_question, ir_csat_thanks). The tab is not shown in the menu.

### Buttons and actions
| Control | What it does | Route |
|---|---|---|
| Save settings (header) | Saves all sections on the page (section=all) | POST `/platform/clients/<key>/settings/save` |
| WhatsApp provider switch (External or Meta) | Saves the active provider at once (section=provider) | POST `/platform/clients/<key>/settings/save` |
| Test External (Test WhatsApp) | Tests the External API and fills the checklist | POST `/platform/clients/<key>/settings/test-cheerio` (also `test-whatsapp`) |
| Test Meta | Tests the Meta credentials and fills the checklist | POST `/platform/clients/<key>/settings/test-meta` |
| Test Page Messaging | Tests the Facebook Page messaging connection | POST `/platform/clients/<key>/settings/test-page-messaging` |
| Refresh checklist (Go Live) | Re-runs the test for the active provider | POST `.../settings/test-cheerio` or `.../test-meta` |
| Show or hide secret (eye) | Shows or hides a masked secret field | none |
| Generate verify token (Webhooks, Step 1) | Creates a verify token (starts with "whstapp_") and saves it | POST `.../settings/setup-webhook` (action=generate_token) |
| Save public URL (Webhooks, Step 2) | Saves the public HTTPS base URL | POST `.../settings/setup-webhook` (action=save_public_url) |
| Auto-detect (Webhooks, Step 2) | Detects a live or tunnel HTTPS address and saves it | POST `.../settings/setup-webhook` (action=auto_public_url) |
| Test callback (Webhooks, Step 3) | Tests the webhook verification challenge | POST `.../settings/setup-webhook` (action=test_challenge) |
| Copy buttons (token, callback, SES URL) | Copies text to the clipboard | none |
| Test Email Provider | Asks for a recipient, then sends a test email | POST `.../settings/test-email` |
| Test Connection (AI) | Checks the Gemini key and model | POST `.../settings/test-ai` |
| Test (ElintOm) | Tests the ElintOm connection | POST `.../settings/test-elintom` |
| Save and sync now (ElintOm) | Saves the ElintOm fields, then runs a sync | POST `.../settings/save` (section=elintom), then POST `.../settings/sync-elintom` |
| Save (AI Voice Agent) | Saves this client's voice settings (section=voiceagent) | POST `.../settings/save` |
| Test connection (AI Voice Agent) | Tests the voice agent for this client | POST `.../settings/test-voice-agent` |
| Expand all / Collapse all (AI) | Opens or closes all AI panels | none |
| Save cart reminder settings | Saves the cart reminder configuration | POST `.../settings/cart-reminders` |
| Send now (cart row) | Sends the reminder for one cart | POST `.../settings/cart-reminders/<id>/send` |
| Create new secret (WooCommerce) | Creates a new secret for the WooCommerce delivery URL | POST `.../settings/cart-reminders/rotate` |
| Save (Shopify signing key) | Saves the Shopify signing key (exact route not traced) | (cart reminders settings) |
| Expand all / Collapse all (Cart) | Opens or closes the cart panels | none |
| Generate key (API Keys) | Creates an API key for the client's main admin user | POST `.../settings/api-tokens/generate` |
| Customer sync switch (per key) | Turns customer sync on or off for that key | POST `.../settings/api-tokens/<id>/sync` |
| Revoke (per key) | Deletes the API key | POST `.../settings/api-tokens/<id>/delete` |
| Copy URL / Copy JSON (MCP) | Copies the MCP URL or JSON config | none |
| Download connector (MCP) | Serves the MCP connector file | GET `.../settings/mcp-server` |

### Step by step
**Task: Switch the WhatsApp provider**
1. Open WhatsApp Provider.
2. Click External or Meta Cloud API. The page saves at once and shows "<provider> is now active".

**Task: Connect Meta with saved fields**
1. Fill the Meta app and Manual credentials fields.
2. Click Save settings.
3. Click Test Meta and read the checklist. Fix any item marked Fix.

**Task: Set up the inbound webhook**
1. Open Webhooks.
2. Step 1: click Generate verify token.
3. Step 2: paste a public HTTPS base URL and click Save public URL, or click Auto-detect.
4. Step 3: click Test callback. Copy the callback URL and verify token into the provider's console.

**Task: Test the email provider**
1. Open Email Provider and fill the chosen provider's fields.
2. Click Save settings.
3. Click Test Email Provider and enter a recipient address. A success message shows when sent.

**Task: Create an API key for the client**
1. Open Developer API Keys.
2. Enter a key name and click Generate key.
3. Copy the key from the result box when it appears.

**Task: Set up cart reminders**
1. Open Cart Reminders and pick an approved WhatsApp template.
2. Set send after (minutes), max reminders, gap (hours) and country code.
3. Tick the consent options that apply to this store.
4. Click Save cart reminder settings. For WooCommerce, copy the delivery URL and secret into the store.

### Rules and limits
- Only a platform super admin who owns the client (or the main admin) can use these settings. Client users are blocked.
- Saves write activity log entries for the sections traced (for example "Cart reminder settings saved", "API key generated").
- Secret fields (API keys, tokens, app secret, PIN, SMTP password, ElintOm key, voice key, AI key): a blank value or a masked value (contains a bullet dot character) keeps the stored value.
- Meta two-step PIN: exactly 6 digits.
- Lead login config ID: 5 to 32 digits.
- Quiet hours: both start and end (HH:MM) are required and must differ. Leave both empty to turn quiet hours off.
- Marketing frequency cap: whole number from 0 to 30 days (0 turns it off).
- WhatsApp provider must be External or Meta.
- Email provider must be SMTP, External, or Amazon SES on this tab. (The server also mentions SendGrid; no SendGrid option was found on this tab, not verified further.)
- Public webhook base must be HTTPS.
- Cart reminders: delay 2 to 10080 minutes (default 60); max reminders 1 to 3 (default 2); gap 1 to 168 hours (default 24); country code up to 4 digits (default 91). The template must be approved.
- API keys: owned by the client's main active admin user. If no active user exists, the key is refused. A new key has full access (permission "*").
- Test buttons call the provider and show a result. They do not change the provider.
- AI Voice Agent for a client: creating the account does not turn calling on. The client must turn it on and confirm consent.

### If something goes wrong
- "Settings are managed by your platform administrator." - a client user opened the page. Ask the platform admin.
- "Client not found." - the client is inactive, or you do not own it.
- "Cannot connect to this client database." - check the client database.
- "Unknown settings action." - the link used an action that does not exist.
- "Meta two-step PIN must be exactly 6 digits." - enter 6 digits or leave it blank.
- "Choose External or Meta." - the provider value was missing.
- "Choose SMTP, SendGrid, External, or Amazon SES." - pick an email provider.
- "Paste HTTPS URL (base or full callback), e.g. https://xxxx.trycloudflare.com" - enter an HTTPS address.
- "Generate verify token first (Step 1)." - run Step 1 before Step 3.
- "This client has no active admin user to own the API key. Add an active user first." - add an active user in the client workspace.
- "Lead Login Config ID must be the numeric Facebook configuration ID." - fix the value.
- Auto-detect fails: the page shows a hint from the server. Enter the public HTTPS address manually.
- Test fails with a provider error: read the result text on the same tab and the Go Live details.

## Platform > Client wallet
> **Pre-requisites**
> - The client is owned by you (or you are the main super admin).
> - The client database is reachable.

**Where:** `/platform/clients/<key>/wallet` | **Controller:** `PlatformWallet::client` (actions: `PlatformWallet::action`, transactions: `PlatformWallet::transactionsData`)

The WhatsApp wallet of one client. Turn charging on or off, add or deduct money, set pricing, limits and alerts, and see the transactions.

### What you see on the screen
- **Header:** "Client" back link to the client deep view.
- **Balance card:** current balance in the wallet currency, with the currency code.
- **Charging card:** a switch that shows Charging is on or off, with an Active or Inactive status.
- **Free service replies card:** used this month out of 1,000 free service replies, with a progress bar.
- **Add or deduct money card:** radio buttons Add money or Deduct, amount, quick amounts (500, 1,000, 5,000, 10,000), note, and Save.
- **Settings card ("Pricing, limits and alerts"):**
  - Pricing: Platform markup (%) and GST / tax (%).
  - Spending limits: Daily limit and Monthly limit.
  - Low-balance alert: Alert below, and Top-up amount.
  - Save changes button in the card header.
- **Transactions card:** search, sort and paging table with columns Date, Type, Details, Amount and Balance. Type filter: All types, Recharge, Message / deduction, Refund.

### Buttons and actions
| Control | What it does | Route |
|---|---|---|
| Client (back link) | Returns to the client deep view | GET `/platform/clients/<key>` |
| Charging switch (on or off) | Turns charging on or off. Asks for confirmation when turning off. | POST `/platform/clients/<key>/wallet` (action=enable or disable) |
| Add money / Deduct radio and Save | Adds or deducts the amount, with the note | POST `/platform/clients/<key>/wallet` (action=credit or debit) |
| Quick amount chips | Fill the amount field | none |
| Save changes (Pricing, limits and alerts) | Saves markup, GST, limits, alert and top-up | POST `/platform/clients/<key>/wallet` (action=settings) |
| Type filter and search, sort, paging | Filters and pages the transactions | GET `/platform/clients/<key>/wallet/transactions` |

### Step by step
**Task: Add money**
1. Choose Add money. Enter the amount (minimum 0.01) or a quick amount.
2. Add an optional note (payment reference, up to 255 characters).
3. Click Save. The balance updates without a page reload.

**Task: Deduct money**
1. Choose Deduct. Enter the amount.
2. Enter a note. A note is required for a deduction.
3. Click Save. The deduction is refused if the balance is too low.

**Task: Turn charging on or off**
1. Click the charging switch.
2. For "off", confirm the dialog: "Turn this wallet off? Messages will no longer be charged or blocked by balance."

**Task: Set pricing, limits and alerts**
1. Set Platform markup (%) and GST / tax (%).
2. Set the daily and monthly limits, the low-balance alert and the top-up amount.
3. Click Save changes.

### Rules and limits
- Platform markup: 0 to 1000 %. It is added on the Meta price before GST. The client sees only the final price. 0 passes Meta's price through.
- GST / tax: 0 to 100 %. It is added to each message price and to online recharges.
- Low-balance alert, daily and monthly limits, and top-up amount: 0 to 10,000,000. 0 means off.
- Credit or deduct amount: 0.01 to 10,000,000.
- A deduction cannot take the balance below zero.
- Wallet states (computed from balance and alert): Off (charging off), Empty (balance 0 or less), Low (below the alert level, when the alert is above 0), OK.
- Turning charging on does not check the balance. Add balance first, otherwise sending stops at zero.
- Free service replies: 1,000 per month (constant FREE_SERVICE_PER_MONTH).
- Each action is written to the activity log (action "update", module "platform") with the amount and note.
- Save responses return the new values, so the page updates in place. The All clients cache is refreshed for this client.

### If something goes wrong
- "Client not found." / "Cannot connect to the client database." - check ownership and the client database.
- "A note is required when deducting money." - add a note.
- "Enter an amount between 0.01 and 10,000,000." - fix the amount.
- "Balance is lower than the amount to deduct." - deduct less, or add money first.
- "Low balance alert must be between 0 and 10,000,000." - fix the value.
- "GST must be between 0 and 100 percent." - fix the GST value.
- "Markup must be between 0 and 1000 percent." - fix the markup.
- "Limits and top-up amount must be between 0 and 10,000,000." - fix the value.
- "Your session has expired. Reload the page and try again." - reload and sign in again if needed.
- "Could not load transactions. Reload the page and try again." - reload the page.
- "Connection problem. Nothing was changed." - check the internet connection and try again.

## Platform > Embedded Signup
> **Pre-requisites**
> - Signed in as a platform super admin (non-main admins see their own clients only).
> - App ID, Config ID and App secret are saved on this page before any client can connect.
> - The platform page is opened over HTTPS or localhost. The Facebook SDK must load.
> - The client exists (see All clients).

**Where:** `/platform/meta-tech` | **Controller:** `PlatformClients::metaTech` (saves: `saveMetaTech`; test: `testMetaTech`; connect: `connectEmbeddedSignup`; status: `clientWhatsAppStatus`)

Sets up the Meta Tech Provider app once for the whole platform. Then connects each client's WhatsApp number through the Meta popup (Embedded Signup).

### What you see on the screen
- **Summary tiles:** App ID (value or Missing), Config ID (value or Missing), App Secret (Encrypted or Missing), Graph API version, Webhook Token (Set or Default).
- **"Your Meta app" card (form):**
  - App ID (required).
  - Config ID (required). This is the Embedded Signup configuration ID.
  - Lead Login Config ID (optional, numeric). Used for Facebook Lead Ads login.
  - App Secret (blank keeps the saved secret).
  - Graph API version (default v25.0).
  - Webhook verify token.
  - Buttons: Save, Test connection, and a link to Meta developer apps.
- **"Meta Console Configuration" card:** read-only copy fields with copy buttons: SDK origin (site URL), Webhook callback URL (`/webhooks`), Verify token, Privacy policy URL, Terms URL, Data deletion URL. Each URL has a preview link.
- **"Connect a client" card:** table of clients with columns Client, WhatsApp (status badge) and a Connect WhatsApp button. The status badge shows Connected (with the phone number ID) when the client already has token, WABA and phone number ID saved. A message says to save the app first when it is not ready.
- **Meta Policy and Go-Live checklist:** a six-step text guide (business verification, products, Config ID, JavaScript SDK domain, webhook fields, app review and going live). It is text only.

### Buttons and actions
| Control | What it does | Route |
|---|---|---|
| Save (Your Meta app) | Saves App ID, Config ID, Lead Login Config ID, App secret, API version and verify token | POST `/platform/meta-tech` |
| Test connection | Calls the Meta Graph API with the App ID and secret; shows the app name and category | POST `/platform/meta-tech/test` |
| Meta developer apps link | Opens Meta's developer console in a new tab | none |
| Copy buttons (Meta Console Configuration) | Copy the SDK origin, webhook URL, verify token and policy URLs | none |
| Connect WhatsApp (per client) | Opens the Meta popup for that client. When Meta returns the result, the page saves the connection. | POST `/platform/meta-tech/connect` |
| Status check (automatic on load) | Reads whether a client is already connected | GET `/platform/meta-tech/client/<key>` |

### Step by step
**Task: Save the Meta app (once)**
1. Enter App ID and Config ID.
2. Enter App secret (the first time, or to change it).
3. Set Graph API version if needed (for example v25.0). Enter the webhook verify token.
4. Click Save. Then click Test connection. The result box shows the app name and ID.

**Task: Connect a client**
1. Check that the client shows in the list.
2. Click Connect WhatsApp on that client's row.
3. Complete the Meta popup and choose the WhatsApp number.
4. The result box says "WhatsApp connected for <key>. Access token, WABA ID, and Phone Number ID saved." The row shows Connected.

### Rules and limits
- App ID for the test: digits only, 5 to 32 characters.
- API version for the test: looks like v25.0 (v, then 1 or 2 digits, a dot, then 1 or 2 digits).
- Test connection uses the app ID and secret as an app access token and reads the app's name and category.
- The App secret is stored encrypted. The page shows it as Encrypted, and a blank field keeps it.
- Connect buttons stay disabled until App ID, Config ID and App secret are saved.
- Connection needs HTTPS (or localhost). Otherwise the page refuses to open the popup.
- Connect exchanges the Meta code for the client's access token, WABA ID and phone number ID, and saves them in that client's settings. Optional business ID and a 6-digit PIN are used when present. Meta warnings are added to the result message. The action is written to the activity log.
- Non-main admins see only their own clients. The main admin sees every client.

### If something goes wrong
- "Save your App ID, Config ID, and App Secret first." - save the app before connecting.
- "Open this platform page over HTTPS or localhost before connecting." - open the page on HTTPS.
- "Facebook SDK failed to load." - check the internet connection, or an ad blocker that blocks Facebook scripts.
- "Missing Embedded Signup auth code." - the popup returned no code. Try again.
- "Client not found." / "Choose a client before connecting WhatsApp." - the client is not yours or not selected.
- "Could not complete the WhatsApp connection. See the application log for details." - read the application log.
- "App ID must be numeric and API version must look like v25.0." - fix the test fields.
- "App ID and App Secret are required to test the Meta connection." - fill both fields.
- "Meta API returned error: ..." - the message comes from Meta; fix the App ID or secret it names.
- "Lead Login Config ID must be the numeric Facebook configuration ID." - fix the value.
- "Could not save the Meta settings. See the application log for details." - read the application log.
- "Could not reach Meta right now. Check the server internet connection and try again." - check the server's internet access.

## Platform > Wallet report
> **Pre-requisites**
> - Signed in as a platform super admin.
> - Clients with wallets exist. Clients without wallet data add zero.
> - For multi-currency totals: exchange rates set on WhatsApp rates (main super admin).

**Where:** `/platform/wallet-report` | **Controller:** `PlatformWallet::report` (tables: `reportClients`, `reportTransactions`; export: `reportCsv`)

Cross-client wallet report: money recharged, spent, refunded, Meta cost, margin and GST, with a per-client table and a transactions table. Export to CSV.

### What you see on the screen
- **Card header:** "Wallet report" and the date range. Quick range chips: Today, 7 days, 30 days, This month, Last month.
- **Filter bar:** From, To (dates), Client (All clients or one client), Type (All types, Recharge, Debit, Refund), Category (All, Marketing, Utility, Authentication, Service, Manual), Country (All countries or one), Apply and Reset.
- **Currency note:** appears when clients use different currencies. Totals are converted to the base currency at current exchange rates. Clients without a rate are added as they are, and a link opens WhatsApp rates.
- **KPI tiles:** Net spent (with spent and refunded), Recharged, Paid messages (with free service, sent and failed counts), Balance now (across N clients).
- **Margin strip:** Billed to clients (ex-GST), Meta cost, Platform margin (with % of billed; green when positive, red when negative), GST collected.
- **Second strip:** Spent on messages, Refunded, Manual deductions.
- **Spend by category** and **Spend by country** bars (empty state: "No paid messages in this period.").
- **By client table:** Client, Balance, Recharged, Net spent, Margin, Share of spend (bar), Paid msgs, Sent, Delivered (with %), Failed, Replies. Has search, sortable headers and paging.
- **Transactions table:** Date, Client, Type, Category, Country, Amount, Balance after, Details. Has search, sortable headers and paging.

### Buttons and actions
| Control | What it does | Route |
|---|---|---|
| Export CSV | Downloads the transactions for the current filters | GET `/platform/wallet-report/csv` |
| Today, 7 days, 30 days, This month, Last month | Sets the From and To dates (keeps other filters) | GET `/platform/wallet-report?from=...&to=...` |
| Apply | Applies the filters | GET `/platform/wallet-report` |
| Reset | Clears the filters back to the default range | GET `/platform/wallet-report` |
| By client search, sort and paging | Works on the client table | GET `/platform/wallet-report/clients` |
| Transactions search, sort and paging | Works on the transactions table | GET `/platform/wallet-report/transactions` |
| Client name (link) | Opens that client's wallet page | GET `/platform/clients/<key>/wallet` |
| Set exchange rates (link in currency note) | Opens WhatsApp rates | GET `/platform/wa-rates` |

### Step by step
**Task: Get a month of spend for one client**
1. Choose the client in Client.
2. Choose This month (or set From and To).
3. Click Apply. Read the KPI tiles and the transactions.

**Task: Export to Excel or CSV**
1. Set the filters you want.
2. Click Export CSV. The file downloads.

### Rules and limits
- Default range: the last 30 days (today minus 29 days, to today).
- Dates must be in the form YYYY-MM-DD. Type, category and country values are checked against a fixed list.
- Net spent = spent minus refunded. Manual deductions are shown but not counted as spend.
- Platform margin = billed (ex-GST) minus Meta cost.
- CSV: up to 50,000 rows. UTF-8 with a BOM. File name: `wallet-report-<from>-to-<to>.csv`. Columns: Date, Client, Type, Category, Country code, Currency, Amount, Balance after, Reference, Details. Cells starting with =, +, -, @ or a tab get a leading apostrophe. Each export is logged.
- The client table is cached for 5 minutes per admin and filter set.
- Client table search matches name, key and currency. Transactions search matches details, reference, category, type and country code.

### If something goes wrong
- All totals show 0: no wallet data for the chosen dates or client, or the client databases are unreachable.
- Note "No rate for <codes>; those clients are added as they are": add the exchange rates on WhatsApp rates.
- A client is missing from the Client list: you do not own it (non-main admins see only their clients).
- Table does not load: reload the page.

## Platform > WhatsApp rates
> **Pre-requisites**
> - Signed in as the main platform super admin. Other admins are redirected with "Only the main platform super admin can change WhatsApp rates."
> - Exchange rates set for every currency that is in use (otherwise messages in that currency are refused).
> - For the import: the Meta rate card file or its link (for example from Meta's pricing page).

**Where:** `/platform/wa-rates` | **Controller:** `PlatformWallet::rates` (saves: `saveRate`, `saveRatesBulk`, `saveCurrency`, `saveFx`, `refreshFx`, `importRates`, `deleteRate`; data: `ratesData`; currency locks: `currencyLocks`)

The price list for WhatsApp messages by receiver country, the exchange rates that convert each currency to the base currency, the currency catalogue, and the Meta rate card import.

### What you see on the screen
- **Intro text:** rates are per message, before tax. Meta changes prices on 1 Jan, Apr, Jul and Oct. The service category is free-form replies after the free messages each month.
- **Rate grid:** a table with columns Country, Status, Currency (dropdown per row), Marketing, Utility, Authentication, Service (number inputs, up to 4 decimals), and a remove (x) button. Filter chips: All, With a rate, Not set. A bar appears when there are unsaved changes, with the count, Discard and Save changes.
- **Exchange rates card:** one input per currency: "1 unit of <currency> = X in the base currency". Shows Last updated, and warns about missing rates. Buttons: Fetch latest rates and Save exchange rates.
- **Currencies card:** table of Code, Symbol, Name, Exchange rate, with a Save button per row. Add currency form: New currency code (3 letters), Symbol (up to 8 characters), Name (up to 60 characters), and Add currency.
- **Add country card:** Country (choose one without a row; "Other countries (fallback rate)" is available until it exists), Currency, Marketing, Utility, Authentication, Service rates, and Add country.
- **Import Meta rate card (collapsed "details"):** explains how to get the file, a link field (https Meta or Facebook link recommended), a file upload (xlsx or csv), a currency dropdown (currencies Meta publishes), and Import rates.

### Buttons and actions
| Control | What it does | Route |
|---|---|---|
| Discard | Drops unsaved changes in the grid | none |
| Save changes (grid) | Saves every edited row, across pages | POST `/platform/wa-rates/bulk` |
| Filter chips (All, With a rate, Not set) | Filters the grid rows | GET `/platform/wa-rates/data` |
| Remove (x) on a row | Deletes that country's rate (asks for confirmation) | POST `/platform/wa-rates/<code>/delete` |
| Fetch latest rates | Fills exchange rates from the public daily feed (open.er-api.com) | POST `/platform/wa-rates/fx/refresh` |
| Save exchange rates | Saves the exchange rates you typed | POST `/platform/wa-rates/fx` |
| Save (currency row) | Saves that currency's symbol and name | POST `/platform/wa-rates/currency` |
| Add currency | Adds a currency (exchange rate starts empty) | POST `/platform/wa-rates/currency` |
| Add country | Adds a rate row for a country | POST `/platform/wa-rates` |
| Import rates | Imports the Meta rate card from a link or file | POST `/platform/wa-rates/import` |

### Step by step
**Task: Change a country's rate**
1. Find the country in the grid (use the filter or scroll).
2. Edit the rate boxes or the currency. The row turns marked as changed.
3. Click Save changes.

**Task: Add a country**
1. In Add country, choose the country and its currency (the form picks the country's default currency).
2. Enter the four rates.
3. Click Add country.

**Task: Set exchange rates**
1. In Exchange rates, click Fetch latest rates, or type the values yourself.
2. Click Save exchange rates.

**Task: Add a currency**
1. In Currencies, enter the code (for example KWD), symbol and name.
2. Click Add currency. Then enter its exchange rate in Exchange rates.

**Task: Import the Meta rate card**
1. Open Import Meta rate card.
2. Paste the "list rates" link for your currency, or upload the xlsx or csv file.
3. Choose the currency of the file and click Import rates. Confirm the warning that rates will be overwritten.

### Rules and limits
- Rates per category: 0 to 99,999, up to 4 decimals. Country code: digits only, or "other".
- Currency change lock: if clients in a country already have wallet transactions or a balance, that country's currency cannot change. The grid shows an alert and restores the old currency. Other changes in the same save still apply.
- Bulk save reports saved countries and any refused rows.
- Exchange rate: must be above 0 and up to 1,000,000. Blank means keep the saved value. A currency with no rate cannot be converted, so messages in that currency are refused.
- Deleting a rate removes that country row only.
- Import: currency must be one Meta publishes rates in. Files up to 3 MB: xlsx, csv or txt. Link must be an HTTPS Meta or Facebook address. Existing rates for each country found in the file are overwritten. Regional rows and unknown rows are skipped and listed (first 15).
- Fetch latest rates calls the public feed https://open.er-api.com with no key.
- Every save and import is written to the activity log.

### If something goes wrong
- "Enter a calling code (digits only, or \"other\") and valid rates." - fix the country code and rates (0 to 99,999).
- "Saved N. Not saved (check the rates): ..." - the listed countries had invalid rates.
- "Rates saved, but the currency was not changed. ..." - the currency lock blocked a currency change. Read the message for the clients involved.
- "The currency for <country> cannot be changed because clients there already have wallet transactions (...)." - keep the current currency or ask the clients to be reviewed first.
- "Choose one of the currencies Meta publishes rates in." - pick a listed currency.
- "Upload the rate card file from Meta (xlsx or csv, up to 3 MB) or paste its link." - add a file or link.
- "Could not reach the exchange rate service. Enter the rates by hand or try again." - enter rates manually.
- "This server cannot read spreadsheets (PHP zip/xml missing). Save the rate card as CSV and upload that." - save as CSV.
- "The spreadsheet could not be read. Save it as CSV and upload that." - save as CSV.
- "No rates found. Use the rate card CSV downloaded from Meta (it needs Market, Marketing, Utility, Authentication, Service columns)." - use Meta's file.
- "A currency code is three letters, like USD." - fix the code.
- "Enter the symbol (up to 8 characters), for example $ or AED." - fix the symbol.
- "No exchange rate is set for X to Y, so the wallet currency was not changed. Add it under Wallet rates." - add the exchange rate first.
- "Saved N exchange rates. Not saved (enter a number above 0): ..." - fix the listed currencies.

## Platform > Online payments
> **Pre-requisites**
> - Signed in as the main platform super admin. Others are redirected with "Only the main platform super admin can change payment settings."
> - Razorpay account with key ID and key secret (test or live), and/or Mswipe credentials from Mswipe.
> - A public HTTPS address for the webhooks (they do not reach localhost).

**Where:** `/platform/payments` | **Controller:** `PlatformPayments::index` (saves: `save`, `saveMswipe`; tests: `test`, `testMswipe`)

Settings for online wallet recharges. Clients can add money with Razorpay or with a Mswipe payment page. Money goes to your payment account and the client's wallet is credited.

### What you see on the screen
- **Razorpay card:**
  - Enable online recharge for clients (switch).
  - Key ID (placeholder rzp_test_xxxxxxxx).
  - Key secret (blank keeps the saved secret).
  - Webhook secret (blank keeps the saved secret), and the webhook URL to add in Razorpay (`/webhooks/razorpay`), with the events payment.captured, order.paid and payment_link.paid.
  - Text note: GST on recharges is set per client wallet and shown on invoices.
  - Minimum recharge (default 100) and Maximum recharge (default 100000).
  - Invoice details: Company name, GSTIN, Address.
  - Buttons: Save and Test saved keys.
- **Mswipe (Pay By Link) card:**
  - Enable Mswipe for client recharges (switch).
  - Environment: UAT (testing) or Live.
  - Customer code (custcode), User ID, Client ID, Password (blank keeps it).
  - Fallback mobile (10 digits). Mswipe needs a customer mobile number; this is used when the paying user has none.
  - Back-posting URL (`/webhooks/mswipe`) to register with Mswipe, and a note to add `php spark payments:reconcile` to cron every 10 minutes.
  - Buttons: Save Mswipe and Test saved credentials.

### Buttons and actions
| Control | What it does | Route |
|---|---|---|
| Save (Razorpay) | Saves the Razorpay and invoice settings | POST `/platform/payments` |
| Test saved keys | Calls Razorpay with the saved keys and reports the result | POST `/platform/payments/test` |
| Save Mswipe | Saves the Mswipe settings | POST `/platform/payments/mswipe` |
| Test saved credentials | Calls Mswipe and reports the result | POST `/platform/payments/mswipe/test` |

### Step by step
**Task: Set up Razorpay**
1. Enter Key ID and Key secret. Set Minimum and Maximum recharge.
2. Fill Invoice details (company, GSTIN, address).
3. Tick Enable online recharge for clients. Click Save.
4. Click Test saved keys. A success message means the keys work.
5. In Razorpay, add the webhook URL with the three events and paste the webhook secret here.

**Task: Set up Mswipe**
1. Choose the environment (UAT first). Enter customer code, User ID, Client ID and Password.
2. Enter the fallback mobile (10 digits).
3. Tick Enable Mswipe. Click Save Mswipe.
4. Click Test saved credentials. Ask Mswipe to register the back-posting URL.
5. Add `php spark payments:reconcile` to cron (every 10 minutes).

### Rules and limits
- Razorpay Key ID: blank, or starts with rzp_test_ or rzp_live_ followed by letters and digits.
- Recharge minimum: at least 1. Maximum: at least the minimum and no more than 10,000,000. Otherwise "Check the minimum and maximum amounts."
- Invoice company: up to 120 characters. Address: up to 400. GSTIN: up to 20 characters, saved in capitals.
- Mswipe fallback mobile: if given, at least 10 digits. The last 10 digits are stored.
- Mswipe environment: Live only when Live is chosen; otherwise UAT.
- Secrets (Razorpay key secret, webhook secret, Mswipe password) are stored encrypted. A blank value keeps the saved one.
- Test buttons make real calls to Razorpay or Mswipe.
- Per the on-screen text: Mswipe credits the wallet only after Mswipe's status API confirms the payment. The back-post only triggers a check. The Razorpay webhook credits the wallet even if the client closes the browser.
- Each save is written to the activity log.

### If something goes wrong
- "Check the minimum and maximum amounts." - fix the recharge limits.
- "The key id should look like rzp_test_xxxx or rzp_live_xxxx." - fix the Key ID.
- "Razorpay rejected the keys. Check the key id and secret." - re-check the Key ID and secret for the same mode.
- "Connected to Razorpay." - the keys work.
- "The fallback mobile number must have 10 digits." - fix the number.
- "Mswipe rejected the credentials. Check user id, client id, password and customer code." (the message starts with "Mswipe rejected the credentials") - check each Mswipe field.
- "Connected to Mswipe (UAT)." or "(LIVE)" - the credentials work for that environment.
- Webhook not crediting: the webhook URL must be public HTTPS. Check the webhook secret, and run payments:reconcile on cron.

## Platform > AI voice agent
> **Pre-requisites**
> - Signed in as the main platform super admin. Others are redirected with "Only the main platform super admin can change the voice agent settings."
> - The voice agent server is running. The address is HTTPS unless the server is on the same computer.
> - The voice agent dashboard login (username and password) and a leads key.

**Where:** `/platform/voice-agent` | **Controller:** `PlatformVoiceAgent::index` (actions: `load`, `saveConnection`, `ping`, `saveAgent`, `saveSettings`, `generateKey`, `createAccount`, `sipSetup`, `testWebhook`)

Connects Sateri Connect to one AI voice agent server that every client uses. Sets the agent script and voice, the server settings, and gives a client its own voice agent account when needed.

### What you see on the screen
- **Intro:** one calling server for every client. Clients turn calling on in their own Settings. The address and keys are set once here.
- **1. Connection card:** Voice agent address, Dashboard username, Dashboard password (blank keeps it), Leads API key (blank keeps it; sent as X-API-Key when a lead is handed over). Buttons: Save connection, Test connection, Create key and apply, Load settings from the voice agent.
- **2. Agent script and voice** (shown after Load): Agent name; Language (Default, Auto (detect), English (India), Hindi, Marathi); Script (what the agent should do, up to 20,000 characters; blank uses the built-in sales script); Speech to text and Text to speech (Default, Deepgram, Sarvam); Voice (optional); AI model (optional); Calling number; Calling hours (for example 09:00-20:00); Country (2 letters); Time zone; Record calls checkbox. Button: Save agent.
- **3. Server settings** (shown after Load): fields come from the voice agent's own settings, grouped by its groups. Secret fields show "saved" and a blank box keeps the value. Buttons: Save server settings and Create SIP trunks. A Send test button appears next to N8N_ fields. Note: the LiveKit, Deepgram, Groq and Sarvam keys are read from the voice agent's own .env file and cannot be edited here.
- **4. A client with its own script and do-not-call list:** Client dropdown and Create account and connect this client. A result box shows the login and leads key once. A line lists the existing voice agent accounts (after Load).

### Buttons and actions
| Control | What it does | Route |
|---|---|---|
| Save connection | Saves address, username, password (if typed) and leads key (if typed) | POST `/platform/voice-agent/connection` |
| Test connection | Checks the voice agent answers with the leads key | POST `/platform/voice-agent/ping` |
| Create key and apply | Creates a new leads key, applies it on the voice agent and saves it here (asks for confirmation) | POST `/platform/voice-agent/leads-key` |
| Load settings from the voice agent | Reads the agent, tenant, server settings and accounts | GET `/platform/voice-agent/load` |
| Save agent | Saves the agent script, voice and calling settings on the voice agent | POST `/platform/voice-agent/agent` |
| Save server settings | Saves the changed server settings (blank secrets are not sent) | POST `/platform/voice-agent/settings` |
| Create SIP trunks | Asks the voice agent to create SIP trunks. No confirmation step in the page. | POST `/platform/voice-agent/sip-setup` |
| Send test (N8N_ fields) | Sends a test to that automation webhook | POST `/platform/voice-agent/test-webhook` |
| Create account and connect this client | Creates a voice agent account for the client, saves its address and key in the client's settings (asks for confirmation) | POST `/platform/voice-agent/client-account` |

### Step by step
**Task: Connect to the voice agent**
1. Enter the voice agent address (for example https://voice.yourdomain.com), the dashboard username and password, and the leads key.
2. Click Save connection, then Test connection. "Connected to the voice agent." means it works.
3. If you have no leads key, click Create key and apply.
4. Click Load settings from the voice agent.

**Task: Change the agent script and voice**
1. After Load, edit the fields in 2. Agent script and voice.
2. Click Save agent.

**Task: Change server settings**
1. Edit the fields in 3. Server settings. Leave a secret blank to keep it.
2. Click Save server settings, then reload with Load settings from the voice agent.

**Task: Give one client its own voice agent**
1. In 4, choose the client and click Create account and connect this client.
2. Copy the login and leads key shown in the result box now. It is shown once.
3. The client turns calling on and confirms consent in its own Settings.

### Rules and limits
- Address: http or https with a host and no user name in it. Plain http is allowed only for localhost, 127.0.0.1 or ::1. Any other address must be https.
- Addresses that resolve to link-local (169.254.x.x, fe80::), unspecified (0.0.0.0, ::) or multicast addresses are refused. Private LAN addresses are allowed.
- Dashboard password and leads key are stored encrypted. Blank fields keep the saved values.
- Create key and apply: makes a new 40-character hex key. Clients that use the old key stop working until they use the new one. Clients without their own key switch automatically.
- Calling hours must look like HH:MM-HH:MM (for example 09:00-20:00).
- Agent name default when blank: "Sateri sales assistant". Script: up to 20,000 characters. Country: 2 letters (default IN). Time zone default Asia/Kolkata.
- Server setting names: capital letters, digits and underscores, 3 to 64 characters. Values are sent as typed.
- Create account: username is "c_" plus the client key (letters, digits and underscore, up to 60 characters). A new account gets a random password (shown once). If the account already exists, the password is unchanged and only a new leads key is made.
- A client account created here has its address and key saved in that client's settings with platform use off. Calling stays off until the client turns it on.
- Each successful save, key creation, account creation and SIP setup is written to the activity log.

### If something goes wrong
- "Enter the voice agent address, for example https://voice.yourdomain.com" - fix the address.
- "Use https for a voice agent that is not on this computer." - change to https.
- "The voice agent address does not resolve. Check the name." - check the DNS name.
- "That address is not allowed for a voice agent." - use a normal server address.
- "Save the voice agent address and the leads key first." - complete the connection fields first.
- "The voice agent could not be reached." (or with a reason in brackets) - check the address, that the server runs, and the firewall.
- "The voice agent answered HTTP <code>: ..." - the voice agent returned an error. Check the detail and its logs.
- "Calling hours must look like 09:00-20:00." - fix the hours.
- "Nothing to save." - no changed server setting was entered.
- "The client has no usable key." - the client key has no letters or digits. Fix the client key.
- "The voice agent account could not be found or created." - check the voice agent dashboard login.
- "The account was made, but the client database could not be reached to save the key. Paste the key in the client Settings by hand." - copy the key into the client's Settings (Voice agent).
- "Client not found." - the client is not yours or is inactive.

## Platform > API Usage
> **Pre-requisites**
> - Signed in as a platform super admin. Non-main admins see only their own clients.
> - Clients have API keys (developer API keys) and the client databases are reachable.

**Where:** `/platform/api-usage` | **Controller:** `PlatformApiUsage::index` (data: `clientsData`; per client: `client`; calls: `calls`)

Shows which outside systems call each client's API: keys, call counts for the last 30 days, the latest call, and a day-by-day report with the actual calls. This page is read-only.

### What you see on the screen
- **Title and intro:** "API Usage" and "Last 30 days. Click a count to open the day-wise report..."
- **Refresh button** above the table.
- **Table columns:** Client (name and key), API keys (count), Calls (30 days) (total, ran and failed counts as buttons), Last call, Details (Report toggle).
- **Empty state:** "Create a client first." when there are no clients.
- **Report (when opened):**
  - Filter chips: All, Ran, Failed.
  - One block per day with a table: API (method and endpoint), Ran count, Failed count. Each count opens the calls for that day and API.
  - Call list: Time, Actual API, Result, API key, IP, Time taken. Paged, 30 per page, with Previous and Next.

### Buttons and actions
| Control | What it does | Route |
|---|---|---|
| Refresh | Reloads the client table | GET `/platform/api-usage/data` |
| Report (per row) | Opens the client's report (keys, totals, days) | GET `/platform/api-usage/<key>` |
| All, Ran, Failed chips | Filters the report by outcome | none (no reload) |
| Count button (per day and API) | Opens the calls for that day and API | GET `/platform/api-usage/<key>/calls` |
| Previous, Next (call list) | Moves between call pages | GET `/platform/api-usage/<key>/calls` (page) |

### Step by step
**Task: Find failed API calls for a client**
1. Click Report on the client's row.
2. Click the Failed chip.
3. Click a Failed count on a day to see the calls, then page through them.

### Rules and limits
- A call is "Ran" when its HTTP status is below 400, and "Failed" when it is 400 or more.
- Keys list: name, created, last used, calls, failed and number of distinct IPs in the last 30 days (up to 50 keys).
- Call list: 30 per page. The day must be in the form YYYY-MM-DD. Status filter: all, ok or failed. Method up to 10 characters. Endpoint up to 255 characters.
- Clients you do not own are not listed, and their calls cannot be opened (returns "Client not found or inactive.").
- Read only. Nothing on this page changes data.

### If something goes wrong
- "Client not found or inactive." - the client is inactive, or you do not own it.
- "Pick a valid day." - the day parameter is missing or wrong.
- "Cannot read this client database." - the client database cannot be read. Check the client connection.
- "Report could not be loaded. Try Refresh." - click Refresh.
- "No recorded API calls in the last 30 days." - the client has not used its API in that window.

## Platform > Super admins
> **Pre-requisites**
> - Signed in as the main platform super admin. Others are redirected with "Only the main platform super admin can manage super admins."

**Where:** `/platform/admins` | **Controller:** `PlatformAdmins::index` (table data: `PlatformAdmins::data`; create: `PlatformAdmins::store`)

Lists the platform super admin accounts and adds new ones. Each new admin sees only the clients they create (or that the main admin assigns to them).

### What you see on the screen
- **Add super admin card:** Name (required, 2 to 150 characters), Email (required), Password (required, at least 8 characters), Confirm password (required), and Create super admin button.
- **Platform super admins table:** Name (with a "You" tag for yourself), Email, Access ("Main, all clients" or "Own clients"), Status, Created. Has search, sortable headers and paging. Default order: main admin first.

### Buttons and actions
| Control | What it does | Route |
|---|---|---|
| Create super admin | Creates the account after validation | POST `/platform/admins` |
| Table search, sort and paging | Works on the table | GET `/platform/admins/data` |

### Step by step
**Task: Add a super admin**
1. Enter Name, Email, Password and Confirm password.
2. Click Create super admin.
3. Tell the new admin to sign in at `/login?tenant=_platform`.

### Rules and limits
- Name: 2 to 150 characters. Email: valid, saved in lower case, and unique among super admins.
- Password: at least 8 characters, and the confirmation must match. Passwords are stored hashed.
- New accounts are "Own clients". They see only clients they create or that the main admin assigns.
- The main admin is the oldest account, unless another account is flagged as main.
- This page has no edit, disable or password reset option (not found in code).
- An inactive admin cannot sign in, and an active session of an inactive admin is ended within about a minute.

### If something goes wrong
- "Name must be between 2 and 150 characters." - fix the name.
- "Enter a valid email address." - fix the email.
- "Password must be at least 8 characters." - use a longer password.
- "Password confirmation does not match." - retype the password.
- "A super admin with this email already exists." - use another email.
- "Could not create the super admin." - read the application log.

## Platform > Guide
> **Pre-requisites**
> - Signed in as a platform super admin.

**Where:** `/platform/guide` and `/platform/guide/<type>` | **Controller:** `Guide::index` and `Guide::show`

Built-in documentation for the platform. The guide reads the files in the project's docs folder and shows them with a table of contents.

### What you see on the screen
- Tabs: Local, Production, Meta Publish, Meta Screenshots, Facebook Leads, Social Scheduler, Automations.
- Page with the guide title, subtitle, table of contents and the rendered guide text.

### Buttons and actions
| Control | What it does | Route |
|---|---|---|
| Guide (sidebar) | Opens the guide (Local tab) | GET `/platform/guide` |
| Each tab | Opens that guide | GET `/platform/guide/<type>` |

### Step by step
**Task: Read a guide**
1. Click Guide in the sidebar.
2. Pick a tab. Use the table of contents to jump to a section.

### Rules and limits
- Read only.
- Type names are fixed. An unknown type redirects to the Local guide.
- Guides are shown from the docs folder of the project. The Automations guide is built by the application.
- The client workspace has its own guide at `/guide` (requires guide permission). The platform version uses the platform layout.

### If something goes wrong
- "Guide file not found (docs/<file>)." - the docs file is missing from the project. Restore it.
- Empty page or missing images: the image folder may be missing. Check the docs images folder.

## Platform > Settings and Branding
> **Pre-requisites**
> - Signed in as the main platform super admin. Others are redirected with "Only the main platform super admin can change platform settings."
> - For the Database health part: the schema snapshot file exists (`app/Database/Schema/tables.php`).

**Where:** `/platform/settings` | **Controller:** `PlatformClients::settings` (save: `PlatformClients::saveSettings`). Database health actions use `/platform/schema/<key>/check` and `/repair` (see the Schema check screen).

Sets the console name, tagline, logos and favicon, the "Powered by" credit, the WhatsApp OTP sender for password reset emails, and the database health check for all clients.

### What you see on the screen
- **Site identity card:** Platform name (required), Console tagline (shown under the name in the sidebar).
- **Logo and favicon card:** Platform logo upload with preview and Remove; Browser favicon upload with preview and Remove.
- **Powered by card:** Show credit switch; Provider name; Website; Provider icon upload with preview and Remove. The preview shows what the footer and sidebar will show.
- **WhatsApp OTP for password reset card:** Provider (Meta Cloud API or External), External API key (saved values are hidden), Phone number ID, Access token (saved values are hidden), Template name, Template language, and a switch "Template has a Copy code button" (on for an Authentication template, off for a custom text template).
- **Save settings button:** saves the page and keeps you on it.
- **Database health section:** Check all, Repair all, and a table of clients with Client, Status, Details, Last checked, and Actions (Check, Repair).

### Buttons and actions
| Control | What it does | Route |
|---|---|---|
| Save settings | Saves identity, branding, OTP and the powered-by settings | POST `/platform/settings` |
| Remove (logo, favicon, provider icon) | Marks the file for removal on save | POST `/platform/settings` |
| Check all | Checks every client's schema (no changes) | POST `/platform/schema/<key>/check` for each client |
| Repair all | Creates missing tables, columns and indexes for every client (asks for confirmation) | POST `/platform/schema/<key>/repair` for each client |
| Check (per client) | Checks one client's schema (no changes) | POST `/platform/schema/<key>/check` |
| Repair (per client) | Creates missing items for one client (asks for confirmation) | POST `/platform/schema/<key>/repair` |

### Step by step
**Task: Change the console name and logo**
1. Enter Platform name and Console tagline.
2. Upload a logo and/or favicon, or tick Remove.
3. Click Save settings. The sidebar updates.

**Task: Set the OTP sender for password reset**
1. Choose the provider. For Meta, fill the phone number ID, access token, template name and language.
2. For External, paste the API key.
3. Click Save settings. Saved keys stay hidden; leave a key field blank to keep it.

**Task: Check and repair client databases**
1. Open Database health. The check runs by itself when the tab opens.
2. Read each status. Click Check or Check all to re-run.
3. Click Repair (or Repair all) when a client shows "Needs repair". Confirm.

### Rules and limits
- Platform name is required.
- Logo: png, jpg, jpeg, webp, gif or ico, up to 2 MB. Favicon: up to 512 KB. Provider icon: up to 1 MB. The favicon file picker lists fewer types, but the server accepts the same list for all uploads.
- Uploaded files are stored in the platform uploads folder. A replaced file is deleted.
- Powered by name defaults to "Sateri Technologies" and the website defaults to https://sateritechnologies.com when left empty.
- OTP phone number ID: digits only. OTP template name: lower-case letters, digits and underscore. OTP language: letters and underscore (default en).
- Database health states:
  - Up to date: nothing missing.
  - Needs repair: items are missing. Repair creates them.
  - Attention: some items need a manual fix. See details.
  - Connect error: the client database could not be reached.
- Repair only adds missing tables, columns and indexes. It does not change or delete data. A repair that makes changes is written to the activity log.
- If the schema snapshot is missing, the page says so. Deploy it with `php spark schema:snapshot`.

### If something goes wrong
- "Platform name is required." - enter a name.
- "Settings saved. <Label> must be PNG, JPG, WEBP, GIF, or ICO, under <size>." - the upload was too big or the wrong type. Other settings are saved.
- "Settings saved. <Label> could not be uploaded." - try the upload again.
- "Only the main platform super admin can change platform settings." - sign in as the main admin.
- "Client not found or inactive." (from a check or repair) - the client is not yours or is inactive.
- "Cannot connect to the client database. Check DB name, user and password for this client." - fix the client's database details.
- "Some items need a manual fix (see details)." - read the details shown in the row.
- "Schema snapshot missing" - deploy the snapshot file (see Rules).

## Platform > Schema check
> **Pre-requisites**
> - Signed in as a platform super admin who owns the client (or as the main admin).
> - The client database is reachable.

**Where:** `/platform/schema` (redirects to `/platform/settings#database-health`) | **Controller:** `PlatformSchema::index` (checks: `PlatformSchema::check`; repairs: `PlatformSchema::repair`)

Checks each client database against the app's schema snapshot and can add missing tables, columns and indexes. The screen itself is part of Settings and Branding. This page only redirects there.

### What you see on the screen
- `/platform/schema` shows nothing: it sends you to Settings and Branding, Database health.
- The check and repair results appear in the Database health table (see the Settings and Branding screen).
- Each check returns the client key, database name, state (ok, needs_repair, attention, error), a message, the list of issues per table, the list of changes made, and the time checked.

### Buttons and actions
| Control | What it does | Route |
|---|---|---|
| Schema check (URL) | Redirects to Database health | GET `/platform/schema` |
| Check (per client) | Reports what is missing. Changes nothing. | POST `/platform/schema/<key>/check` |
| Repair (per client) | Creates missing tables, columns and indexes | POST `/platform/schema/<key>/repair` |

### Step by step
**Task: Check one client**
1. Open Settings and Branding and scroll to Database health.
2. Click Check on the client's row.
3. Read the status and details.

**Task: Repair one client**
1. Click Repair on the client's row, and confirm.
2. Wait for "Repaired - database is up to date." or read the remaining items.

### Rules and limits
- The client must be yours (or you are the main admin). Otherwise the response is 404 "Client not found or inactive."
- Check changes nothing. Repair only creates missing tables, columns and indexes. Existing data is not changed.
- Successful repairs are written to the activity log (action "schema_repair").
- Only tables in the snapshot are checked.

### If something goes wrong
- "Client not found or inactive." - not your client, or the client is inactive.
- "Cannot connect to the client database. Check DB name, user and password for this client." - fix the client's database details.
- "N item(s) missing - click Repair." - run Repair.
- "Some items need a manual fix (see details)." - a change needs manual work; read the details.

## Platform > Sign-in, tenants and spark commands
> **Pre-requisites**
> - MySQL is running and the master database `sateri_master` exists or can be created.
> - Shell access to the project folder for the spark commands.

**Where:** `/login?tenant=_platform` (super admin) and `/login` (client users) | **Controller:** `Auth::attemptLogin` (login), `PlatformClients::enter` (open workspace), `PlatformAuthFilter` (platform pages)

Plain explanation of how each kind of user signs in, how the app finds the right client database, how a super admin opens a client workspace, and the spark commands that set up master and clients.

### Two kinds of users, in simple words
- **Super admin (platform admin):** stored in the master database (table `platform_admins`). Signs in and manages all clients.
- **Client user:** stored inside that client's own database (table `users`). Each client has its own database.
- The master database also holds the client list (`tenants`) and the login index (`tenant_login_index`) that maps an email to a client.

### What you see on the sign-in page
- Email and password form.
- A link to the super admin sign-in (`/login?tenant=_platform`).
- Optional client key in the URL (`/login?tenant=<key>`). It picks the client directly. An unknown key shows "Client not found or inactive."

### Buttons and actions
| Control | What it does | Route |
|---|---|---|
| Sign in | Checks the email and password (super admin first, then the client) | POST `/login` |
| Super admin sign-in link | Opens the sign-in page in super admin mode | GET `/login?tenant=_platform` |
| Logout (sidebar, super admin or client) | Ends the whole session (platform and workspace) | POST `/logout` |
| Open workspace (All clients or deep view) | Opens the client as its admin (see below) | POST `/platform/clients/<key>/enter` |

### Step by step
**Task: Sign in as super admin**
1. Open `/login?tenant=_platform`.
2. Enter the super admin email and password. You land on `/platform/clients`.

**Task: Sign in as a client user**
1. Open `/login` (or `/login?tenant=<key>` if you know the client key).
2. Enter the email and password. The app finds the client from the email and opens that client's database.

**Task: Open a client workspace as super admin**
1. On All clients, click the arrow icon (or use Open workspace on the deep view).
2. You land on `/dashboard` as the client's first admin user, with full permissions.
3. To return to the platform console in the same browser, open `/platform/clients`. The workspace has no separate exit button. Logout ends both sessions.

**Task: Set up the master database and a super admin (first install)**
1. Run `php spark tenant:ensure-master --create-db --admin-email=you@domain.com` (see the command list below).
2. Save the password it prints, if one was generated.

**Task: Create a client from the command line**
1. Run `php spark tenant:provision -key acme -name "Acme" -database sateri_acme -admin-email admin@acme.test -admin-password "..."`.

### How sign-in and tenant lookup work
1. Super admin check first: the email is checked in the master `platform_admins` table. If the password matches an active admin, you get the platform session and go to `/platform/clients`.
2. Client lookup: if the sign-in page named a client key, that key is used. Otherwise the email is looked up in `tenant_login_index` to find the client key.
3. The app connects to that client's database and checks the password there.
4. The session stores the client key. On every later request the app connects to that same client database.
5. Platform pages need a platform session. `PlatformAuthFilter` checks it, and checks once a minute that the admin is still active.

### Rules and limits
- Wrong client key or wrong password both show "Invalid email or password." so client keys cannot be guessed.
- Client accounts must have verified email. If not, the user is sent to resend verification.
- Inactive client user: "Your account is inactive. Contact an administrator."
- Too many failed attempts: blocked for 15 minutes ("Too many login attempts. Please try again in 15 minutes."). Limits are per IP and per email (and a higher cap per account).
- Password minimum on the login form: 6 characters.
- Self sign-up is disabled. Client users are created by a workspace admin.
- Opening a workspace starts a new session as the client's admin, with full permissions and a flag that marks it as opened by the platform admin.
- Commands: CLI provisioning has no owner, so the client is visible only to the main admin until an owner is assigned.
- Do not run `php spark migrate -g master`. It would apply app migrations to the master database. Run `php spark migrate` for tenant schema.
- There is no default super admin password. `tenant:ensure-master` either uses the password you give, or makes a random one and prints it once.

### Spark commands for provisioning
```
php spark tenant:ensure-master --create-db [--admin-email=you@domain.com] [--admin-password=...]
php spark tenant:provision -key acme -name "Acme Co" -database sateri_acme -admin-email admin@acme.test -admin-password "ChangeMe123!"
php spark migrate
```
- `tenant:ensure-master`: creates the `sateri_master` database when `--create-db` is given, creates or updates the master tables, and creates the first super admin. Default email: `platform@sateri.local`. Password: from `--admin-password`, or the `PLATFORM_ADMIN_PASSWORD` environment variable, which must be at least 12 characters. If neither is given, a random 20-character password is made and printed once.
- `tenant:provision`: required `-key`. Options: `-name` (default the key), `-database` (default `sateri_<key>`), `-hostname` (default localhost), `-username` (default root), `-password`, `-port` (default 3306), `-admin-email` (default `admin@<key>.local`), `-admin-password` (random and printed if empty), `-admin-name` (default Admin), `-skip-create-db`, `-skip-migrate`. It runs `tenant:ensure-master --create-db` itself when the master is not ready.
- `migrate`: applies tenant schema migrations. The exact behaviour of this command was taken from the project's CLAUDE.md and was not re-run here.
- Client country is not set by the CLI (the default is India, 91). Use the Create client form or the deep view to set the country and mobile number.

### Buttons and actions (summary)
| Control | What it does | Route |
|---|---|---|
| Sign in | Signs in as super admin or client user | POST `/login` |
| Super admin sign-in link | Sign-in page in super admin mode | GET `/login?tenant=_platform` |
| Logout | Ends the session | POST `/logout` |
| Open workspace | Opens a client as its admin | POST `/platform/clients/<key>/enter` |

### If something goes wrong
- "Sign in as platform super admin." - the platform page needs a super admin session. Sign in at `/login?tenant=_platform`.
- "Invalid email or password." - check the email and password. For a client user, the email must be in the login index.
- "Client not found or inactive." - the client key on the sign-in page does not exist or is inactive.
- "Unable to connect to your workspace. Contact support." - the client database cannot be reached. Check the client's database settings.
- "Cannot open that workspace. You are still signed in as platform admin." - the client database cannot be reached from the workspace. The platform session is kept.
- "Master DB not ready. Run: php spark tenant:ensure-master --create-db" - run the command.
- "Platform admin password must be at least 12 characters." - use a longer password for `tenant:ensure-master`.
- "Your account is inactive. Contact an administrator." - a client user is inactive.
- "Your password was changed. Please log in again." - the password changed in another session.

---

---

## More docs

| Doc | Topic |
|-----|--------|
| [WAMP_SETUP.md](WAMP_SETUP.md) | WAMP details |
| [SETTINGS.md](SETTINGS.md) | Every settings field |
| [WEBHOOK_SETUP.md](WEBHOOK_SETUP.md) | Webhooks |
| [USER_GUIDE.md](USER_GUIDE.md) | All modules |
| [CRON_SETUP.md](CRON_SETUP.md) | Auto workers |
| [CHANGELOG_2026-07-29.md](CHANGELOG_2026-07-29.md) | Latest feature notes |

---

**End of guide.**  
Follow Part A ? L in order. Do not skip SSL, tunnel, migrate, or queue.
