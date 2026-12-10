<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\SelfHealingSchema;
use CodeIgniter\Model;

/**
 * One row per call the AI voice agent reports back. Unique call_id, so a repeated report is saved once.
 */
class VoiceCallModel extends Model
{
    use SelfHealingSchema;

    protected $table            = 'voice_calls';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'call_id',
        'contact_id',
        'phone',
        'status',
        'outcome',
        'duration_sec',
        'summary',
        'recording_url',
        'called_at',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'phone'     => 'required|max_length[30]',
        'called_at' => 'required',
    ];
}
