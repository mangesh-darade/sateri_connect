<?php

use App\Libraries\LeadCostReport;
use App\Libraries\MetaInsightsService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Meta Insights rows and the lead cost maths. No Meta call.
 *
 * @internal
 */
final class LeadCostTest extends CIUnitTestCase
{
    public function testInsightsRowBecomesATableRow(): void
    {
        $row = MetaInsightsService::mapRow([
            'date_start' => '2026-12-19', 'account_currency' => 'INR', 'campaign_id' => '11', 'campaign_name' => 'Demo',
            'adset_id' => '22', 'adset_name' => 'Set', 'ad_id' => '33', 'ad_name' => 'Ad',
            'spend' => '123.456', 'impressions' => '1000', 'clicks' => '25',
            'actions' => [['action_type' => 'link_click', 'value' => '25'], ['action_type' => 'lead', 'value' => '4']],
        ], 'act_9');

        $this->assertSame('2026-12-19', $row['insight_date']);
        $this->assertSame('act_9', $row['ad_account_id']);
        $this->assertSame(12346, $row['spend_minor'], 'money in minor units, rounded');
        $this->assertSame(4, $row['leads']);
        $this->assertSame(1000, $row['impressions']);
        $this->assertSame('INR', $row['currency']);
    }

    public function testRowWithoutAdOrDateIsIgnored(): void
    {
        $this->assertNull(MetaInsightsService::mapRow(['date_start' => '2026-12-19'], 'act_1'));
        $this->assertNull(MetaInsightsService::mapRow(['ad_id' => '5', 'date_start' => 'yesterday'], 'act_1'));
    }

    public function testLeadCountFallsBackToGroupedAction(): void
    {
        $row = MetaInsightsService::mapRow([
            'date_start' => '2026-12-19', 'ad_id' => '5',
            'actions' => [['action_type' => 'onsite_conversion.lead_grouped', 'value' => '7']],
        ], 'act_1');

        $this->assertSame(7, $row['leads']);
    }

    public function testCostPerLeadAndReplyShare(): void
    {
        $row = LeadCostReport::row('11', 'Demo', 'INR', 100000, 5000, 200, 10, 8, 6);

        $this->assertSame(12500, $row['cost_per_lead_minor'], '1000.00 spent / 8 leads = 125.00');
        $this->assertSame(75, $row['reply_percent']);
    }

    public function testNoLeadsMeansNoCostPerLead(): void
    {
        $row = LeadCostReport::row('11', 'Demo', 'INR', 50000, 0, 0, 0, 0, 0);

        $this->assertNull($row['cost_per_lead_minor']);
        $this->assertNull($row['reply_percent']);
    }
}
