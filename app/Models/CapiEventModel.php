<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\SelfHealingSchema;
use CodeIgniter\Model;

/**
 * Business events (Lead, Purchase) of Click-to-WhatsApp contacts, waiting to be sent to the Meta Conversions API.
 * Unique event_id, so the same sale is never queued twice.
 */
class CapiEventModel extends Model
{
    use SelfHealingSchema;

    protected $table            = 'capi_events';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'event_id',
        'event_name',
        'contact_id',
        'ctwa_clid',
        'event_time',
        'value',
        'currency',
        'status',
        'attempts',
        'next_attempt_at',
        'last_error',
        'sent_at',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'event_id'   => 'required|max_length[80]',
        'event_name' => 'required|in_list[Lead,Purchase]',
        'ctwa_clid'  => 'required|max_length[255]',
        'status'     => 'permit_empty|in_list[pending,sent,failed]',
    ];
}
