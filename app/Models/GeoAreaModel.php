<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\SelfHealingSchema;
use CodeIgniter\Model;

/**
 * States, districts and tahsils of a country, for the audience area pickers (see AdsAreaService).
 */
class GeoAreaModel extends Model
{
    use SelfHealingSchema;

    protected $table            = 'geo_areas';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = ['country_code', 'level', 'code', 'parent_id', 'name'];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $updatedField  = '';

    protected $validationRules = [
        'country_code' => 'required|exact_length[2]',
        'level'        => 'required|in_list[state,district,tahsil]',
        'code'         => 'required|is_natural_no_zero',
        'name'         => 'required|max_length[120]',
    ];

    /** Mirrors migration 2026-12-23-110000_CreateGeoAreas for SelfHealingSchema. */
    protected array $schemaColumns = [
        'id'           => 'int unsigned NOT NULL AUTO_INCREMENT',
        'country_code' => 'char(2) COLLATE utf8mb4_general_ci NOT NULL',
        'level'        => 'varchar(10) COLLATE utf8mb4_general_ci NOT NULL',
        'code'         => 'int unsigned NOT NULL',
        'parent_id'    => 'int unsigned DEFAULT NULL',
        'name'         => 'varchar(120) COLLATE utf8mb4_general_ci NOT NULL',
        'created_at'   => 'datetime DEFAULT NULL',
    ];

    protected array $schemaIndexes = [
        'PRIMARY'              => 'PRIMARY KEY (`id`)',
        'uniq_geo_areas_code'  => 'UNIQUE KEY `uniq_geo_areas_code` (`country_code`,`level`,`code`)',
        'idx_geo_areas_parent' => 'KEY `idx_geo_areas_parent` (`country_code`,`level`,`parent_id`)',
    ];
}
