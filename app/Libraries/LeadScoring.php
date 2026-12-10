<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\LeadScoreEventModel;
use Throwable;

/**
 * Lead score of a contact, 0 to 100: a customer message, an ad lead and a paid link raise it.
 * Warm from 10 points, hot from 30. Never throws, so a webhook or a payment is never held up by scoring.
 */
class LeadScoring
{
    public const MAX_SCORE = 100;
    public const WARM_FROM = 10;
    public const HOT_FROM  = 30;

    /**
     * event => [points, how often]: 'day' = once per contact per day, 'once' = once per contact, 'always' = every time.
     */
    public const RULES = [
        'message'      => [2, 'day'],
        'ad_lead'      => [5, 'once'],
        'payment_paid' => [20, 'always'],
        'call_answered' => [5, 'day'],
        'call_interested' => [15, 'day'],
        'deal_won' => [30, 'day'],
    ];

    public static function label(int $score): string
    {
        if ($score >= self::HOT_FROM) {
            return 'Hot';
        }

        return $score >= self::WARM_FROM ? 'Warm' : 'Cold';
    }

    public function add(int $contactId, string $event): void
    {
        if ($contactId <= 0 || ! isset(self::RULES[$event])) {
            return;
        }

        try {
            [$points, $often] = self::RULES[$event];
            $log = model(LeadScoreEventModel::class);

            if ($often !== 'always') {
                $check = $log->where('contact_id', $contactId)->where('event', $event);
                if ($often === 'day') {
                    $check->where('created_at >=', date('Y-m-d 00:00:00'));
                }
                if ($check->countAllResults() > 0) {
                    return;
                }
            }

            $now = date('Y-m-d H:i:s');
            // One statement, so two messages at the same moment cannot overwrite each other, and the score stays between 0 and MAX_SCORE.
            db_connect()->table('contacts')
                ->set('lead_score', 'LEAST(' . self::MAX_SCORE . ', GREATEST(0, lead_score + ' . (int) $points . '))', false)
                ->set('lead_scored_at', $now)
                ->where('id', $contactId)
                ->update();
            $log->insert(['contact_id' => $contactId, 'event' => $event, 'points' => $points]);
        } catch (Throwable $e) {
            log_message('warning', 'Lead scoring failed for {event}: {msg}', ['event' => $event, 'msg' => $e->getMessage()]);
        }
    }
}
