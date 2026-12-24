<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\GeoAreaModel;
use Throwable;

/**
 * States, districts and tahsils for the audience area pickers (Ads > Audiences > Pin an exact area).
 * The list comes from the Local Government Directory of India (lgdirectory.gov.in, open data dump of
 * 08 Dec 2026) in app/Database/Seeds/data/geo_areas_<country>.csv and is loaded into geo_areas the
 * first time a client asks for it. The pickers only narrow the place search; Meta gets map pins.
 */
class AdsAreaService
{
    public const LEVELS = ['state' => null, 'district' => 'state', 'tahsil' => 'district'];

    private const MAX_PARENTS = 100;

    public static function dataFile(string $country): string
    {
        return APPPATH . 'Database/Seeds/data/geo_areas_' . strtolower($country) . '.csv';
    }

    public static function hasData(string $country): bool
    {
        return preg_match('/^[A-Z]{2}$/', $country) === 1 && is_file(self::dataFile($country));
    }

    /**
     * Areas of one level. Districts and tahsils need the ids of the picked parents (states or districts).
     *
     * @param list<int> $parentIds
     */
    public function list(string $country, string $level, array $parentIds): array
    {
        $country = strtoupper(trim($country));
        if (! array_key_exists($level, self::LEVELS)) {
            return ['ok' => false, 'status' => 422, 'message' => 'Choose state, district or tahsil.'];
        }
        if (! self::hasData($country)) {
            return ['ok' => true, 'status' => 200, 'message' => 'State, district and tahsil lists are available for India only.', 'data' => ['available' => false, 'areas' => []]];
        }

        $ids = [];
        foreach ($parentIds as $id) {
            if ((int) $id > 0) {
                $ids[] = (int) $id;
            }
        }
        $ids = array_slice(array_values(array_unique($ids)), 0, self::MAX_PARENTS);
        if ($level !== 'state' && $ids === []) {
            return ['ok' => true, 'status' => 200, 'message' => '', 'data' => ['available' => true, 'areas' => []]];
        }

        $loaded = $this->ensureLoaded($country);
        if (! $loaded['ok']) {
            return $loaded;
        }

        $model = new GeoAreaModel();
        $model->select('id, name, parent_id')->where('country_code', $country)->where('level', $level);
        if ($level !== 'state') {
            $model->whereIn('parent_id', $ids);
        }
        $rows = $model->orderBy('name', 'ASC')->findAll();

        $areas = [];
        foreach ($rows as $row) {
            $areas[] = ['id' => (int) $row['id'], 'name' => $row['name'], 'parent_id' => (int) $row['parent_id']];
        }

        return ['ok' => true, 'status' => 200, 'message' => '', 'data' => ['available' => true, 'areas' => $areas]];
    }

    /** Loads the country's file into geo_areas once. Safe to run twice: the unique code key ignores repeats. */
    public function ensureLoaded(string $country): array
    {
        $model = new GeoAreaModel();
        if ($model->where('country_code', $country)->where('level', 'tahsil')->countAllResults() > 0) {
            return ['ok' => true, 'status' => 200, 'message' => ''];
        }

        $rows = self::readFile(self::dataFile($country));
        if ($rows === []) {
            return ['ok' => false, 'status' => 500, 'message' => 'The area list could not be read.'];
        }

        $db = $model->db;
        try {
            $db->transStart();
            $parentIds = [];
            foreach (array_keys(self::LEVELS) as $level) {
                $batch = [];
                foreach ($rows as $row) {
                    if ($row['level'] !== $level) {
                        continue;
                    }
                    $parentId = null;
                    if ($level !== 'state') {
                        $parentId = $parentIds[$row['parent_code']] ?? null;
                        if ($parentId === null) {
                            continue;
                        }
                    }
                    $batch[] = [
                        'country_code' => $country,
                        'level'        => $level,
                        'code'         => $row['code'],
                        'parent_id'    => $parentId,
                        'name'         => $row['name'],
                        'created_at'   => date('Y-m-d H:i:s'),
                    ];
                }
                foreach (array_chunk($batch, 500) as $chunk) {
                    $db->table('geo_areas')->ignore(true)->insertBatch($chunk);
                }

                $parentIds = [];
                $saved = $db->table('geo_areas')->select('id, code')->where('country_code', $country)->where('level', $level)->get()->getResultArray();
                foreach ($saved as $item) {
                    $parentIds[(int) $item['code']] = (int) $item['id'];
                }
            }
            $db->transComplete();
        } catch (Throwable $e) {
            log_message('error', 'AdsAreaService::ensureLoaded failed for {country}: {msg}', ['country' => $country, 'msg' => $e->getMessage()]);

            return ['ok' => false, 'status' => 500, 'message' => 'The area list could not be loaded. Please try again.'];
        }

        if (! $db->transStatus()) {
            return ['ok' => false, 'status' => 500, 'message' => 'The area list could not be loaded. Please try again.'];
        }

        log_activity('load', 'ads', 'Loaded the state, district and tahsil list for ' . $country, ['rows' => count($rows)]);

        return ['ok' => true, 'status' => 200, 'message' => ''];
    }

    /**
     * Rows of a data file: level, code, parent_code, name. Bad lines are skipped.
     *
     * @return list<array{level: string, code: int, parent_code: int, name: string}>
     */
    public static function readFile(string $path): array
    {
        if (! is_file($path)) {
            return [];
        }
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return [];
        }

        $rows = [];
        fgetcsv($handle, 0, ',', '"', '');
        while (($line = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            if (count($line) < 4 || ! array_key_exists($line[0], self::LEVELS) || ! ctype_digit($line[1])) {
                continue;
            }
            $name = trim((string) $line[3]);
            if ($name === '' || mb_strlen($name) > 120) {
                continue;
            }
            $rows[] = ['level' => $line[0], 'code' => (int) $line[1], 'parent_code' => (int) $line[2], 'name' => $name];
        }
        fclose($handle);

        return $rows;
    }
}
