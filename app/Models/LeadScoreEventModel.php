<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\SelfHealingSchema;
use CodeIgniter\Model;

/**
 * One row each time a contact's lead score moved (a reply, an ad lead, a paid link).
 */
class LeadScoreEventModel extends Model
{
    use SelfHealingSchema;

    protected $table            = 'lead_score_events';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'contact_id',
        'event',
        'points',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'contact_id' => 'required|is_natural_no_zero',
        'event'      => 'required|max_length[30]',
    ];
}
