<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\SelfHealingSchema;
use CodeIgniter\Model;

/**
 * A follow-up task: a title, an optional contact, an optional due time and an optional person who does it.
 */
class ContactTaskModel extends Model
{
    use SelfHealingSchema;

    protected $table            = 'contact_tasks';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'contact_id',
        'title',
        'due_at',
        'assigned_to',
        'status',
        'done_at',
        'created_by',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'title'  => 'required|max_length[191]',
        'status' => 'permit_empty|in_list[open,done]',
    ];
}
