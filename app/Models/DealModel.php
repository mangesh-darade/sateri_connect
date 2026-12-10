<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\SelfHealingSchema;
use CodeIgniter\Model;

/**
 * A sales deal on the pipeline board: stage new, contacted, qualified, proposal, won or lost.
 */
class DealModel extends Model
{
    use SelfHealingSchema;

    protected $table            = 'deals';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'contact_id',
        'title',
        'value',
        'stage',
        'assigned_to',
        'created_by',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'title' => 'required|max_length[191]',
        'stage' => 'permit_empty|in_list[new,contacted,qualified,proposal,won,lost]',
    ];
}
