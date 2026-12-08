<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * BigDaddy client report: key marketing numbers of one client for a period, cost per click, alert flags from the
 * client's own limits, and plain advice from fixed rules (no AI service, no cost). Reads the connected tools only.
 * Returns ['kpis' => list<[label, value]>, 'alerts' => list<string>, 'insights' => list<string>, 'notes' => list<string>].
 */
class BigDaddyReportService
{
    public function build(BigDaddyService $service, array $limits, int $days): array
    {
        $kpis     = [];
        $notes    = [];
        $alerts   = [];
        $insights = [];
        $sessions = null;
        $search   = null;
        $ads      = [];
        $leads    = null;

        if ($service->isConfigured('ga4')) {
            $result = $service->summary('ga4', $days);
            if ($result['ok']) {
                $kpis[]   = ['Website users', number_format((float) $result['data']['users'])];
                $kpis[]   = ['Website sessions', number_format((float) $result['data']['sessions'])];
                $sessions = (float) $result['data']['sessions'];
            } else {
                $notes[] = 'GA4: ' . $result['message'];
            }
        }
        if ($service->isConfigured('gsc')) {
            $result = $service->summary('gsc', $days);
            if ($result['ok']) {
                $kpis[]  = ['Search clicks', number_format((float) $result['data']['clicks'])];
                $kpis[]  = ['Search impressions', number_format((float) $result['data']['impressions'])];
                $search = ['clicks' => (float) $result['data']['clicks'], 'impressions' => (float) $result['data']['impressions']];
            } else {
                $notes[] = 'Search Console: ' . $result['message'];
            }
        }
        foreach (['gads' => 'Google Ads', 'meta_ads' => 'Meta Ads'] as $module => $label) {
            if (! $service->isConfigured($module)) {
                continue;
            }
            $result = $service->summary($module, $days);
            if (! $result['ok']) {
                $notes[] = $label . ': ' . $result['message'];
                continue;
            }
            $spend  = (float) $result['data']['spend'];
            $clicks = (float) $result['data']['clicks'];
            $kpis[] = [$label . ' spend', number_format($spend, 2)];
            $kpis[] = [$label . ' clicks', number_format($clicks)];
            $ads[$label] = ['spend' => $spend, 'clicks' => $clicks];
        }
        if ($service->isConfigured('lms')) {
            $result = $service->summary('lms', $days);
            if ($result['ok']) {
                $digits = preg_replace('/\D+/', '', (string) ($result['data']['tiles'][0][1] ?? '0')) ?? '0';
                $leads  = (float) $digits;
                $kpis[] = ['Leads (all time)', number_format($leads)];
            } else {
                $notes[] = 'ElintOm leads: ' . $result['message'];
            }
        }

        $spend  = 0.0;
        $clicks = 0.0;
        foreach ($ads as $row) {
            $spend  += $row['spend'];
            $clicks += $row['clicks'];
        }
        if ($ads !== [] && $clicks > 0) {
            $kpis[] = ['Cost per ad click', number_format($spend / $clicks, 2)];
        }

        if ($ads !== [] && $limits['max_spend'] > 0 && $spend > $limits['max_spend']) {
            $alerts[] = 'Ad spend ' . number_format($spend, 2) . ' is above the limit ' . number_format($limits['max_spend'], 2) . ' for the last ' . $days . ' days.';
        }
        if ($sessions !== null && $limits['min_sessions'] > 0 && $sessions < $limits['min_sessions']) {
            $alerts[] = 'Website sessions ' . number_format($sessions) . ' are below ' . number_format($limits['min_sessions']) . ' for the last ' . $days . ' days.';
        }
        if ($ads !== [] && $spend > 0 && $sessions !== null && $sessions === 0.0) {
            $alerts[] = 'Ads are spending but the website got no sessions. Check the tracking code and the landing page.';
        }

        foreach ($ads as $label => $row) {
            if ($row['spend'] > 0 && $row['clicks'] === 0.0) {
                $insights[] = $label . ' spent ' . number_format($row['spend'], 2) . ' with no clicks. Check the ad approval status and the audience.';
            }
        }
        if (count($ads) === 2) {
            $cpc = [];
            foreach ($ads as $label => $row) {
                if ($row['clicks'] > 0) {
                    $cpc[$label] = $row['spend'] / $row['clicks'];
                }
            }
            if (count($cpc) === 2) {
                asort($cpc);
                $labels = array_keys($cpc);
                $values = array_values($cpc);
                if ($values[0] > 0 && $values[1] > $values[0] * 2) {
                    $insights[] = $labels[1] . ' costs more than double per click than ' . $labels[0] . ' (' . number_format($values[1], 2) . ' against ' . number_format($values[0], 2) . '). Think about moving some budget to ' . $labels[0] . '.';
                }
            }
        }
        if ($sessions !== null && $clicks > 0 && $sessions < $clicks * 0.5) {
            $insights[] = 'The website got fewer sessions than half of the ad clicks. Check page speed, the landing page address and that the tracking code loads before people leave.';
        }
        if ($search !== null && $search['impressions'] >= 1000 && $search['clicks'] / $search['impressions'] < 0.01) {
            $insights[] = 'Search click rate is below 1 percent. Improve the page titles and descriptions of the pages that show most in Search Console.';
        }
        if ($ads !== [] && ! $service->isConfigured('ga4')) {
            $insights[] = 'Ads are connected but GA4 is not, so website results of the ads cannot be seen. Connect GA4 for this client.';
        }
        if ($ads === [] && $sessions !== null && $sessions > 0) {
            $insights[] = 'No ad account is connected for this client. Connect Google Ads or Meta Ads to see the cost of the traffic.';
        }
        if ($leads !== null && $leads > 0 && $ads !== [] && $spend > 0) {
            $insights[] = 'Lead count is for all time, so compare it with spend only over the same dates in ElintOm.';
        }

        return ['kpis' => $kpis, 'alerts' => $alerts, 'insights' => $insights, 'notes' => $notes];
    }
}
