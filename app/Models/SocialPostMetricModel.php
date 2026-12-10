<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\SelfHealingSchema;
use CodeIgniter\Model;

/**
 * Views, likes, comments, shares and reach of a published social post, read back by `social:insights`.
 */
class SocialPostMetricModel extends Model
{
    use SelfHealingSchema;

    protected $table            = 'social_post_metrics';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'target_id',
        'captured_at',
        'views',
        'likes',
        'comments',
        'shares',
        'reach',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'target_id'   => 'required|is_natural_no_zero',
        'captured_at' => 'required',
    ];
}
