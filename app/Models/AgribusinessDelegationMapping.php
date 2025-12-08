<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AgribusinessDelegationMapping extends Model
{
    use HasFactory;

    protected $fillable = [
        'agribusiness_reference',
        'delegation_group',
    ];

    /**
     * Get all agribusiness references for a specific delegation group
     *
     * @param string $group
     * @return array
     */
    public static function getByGroup($group)
    {
        return self::where('delegation_group', $group)
            ->orderBy('agribusiness_reference')
            ->pluck('agribusiness_reference')
            ->toArray();
    }

    /**
     * Get all groups as an associative array
     *
     * @return array
     */
    public static function getAllGrouped()
    {
        $mappings = self::orderBy('agribusiness_reference')->get();

        $grouped = [];

        foreach ($mappings as $mapping) {
            if (!isset($grouped[$mapping->delegation_group])) {
                $grouped[$mapping->delegation_group] = [];
            }
            $grouped[$mapping->delegation_group][] = $mapping->agribusiness_reference;
        }

        return $grouped;
    }

    /**
     * Get all unique delegation groups
     *
     * @return array
     */
    public static function getAllDelegations()
    {
        return self::select('delegation_group')
            ->distinct()
            ->orderBy('delegation_group')
            ->pluck('delegation_group')
            ->toArray();
    }

    /**
     * Sync agribusiness references for a specific group
     *
     * @param string $group
     * @param array $references
     * @return void
     */
    public static function syncGroup($group, array $references)
    {
        // Remove existing mappings for this group
        self::where('delegation_group', $group)->delete();

        // Insert new mappings
        $data = array_map(function($reference) use ($group) {
            return [
                'agribusiness_reference' => $reference,
                'delegation_group' => $group,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }, $references);

        if (!empty($data)) {
            self::insert($data);
        }
    }

    /**
     * Check if an agribusiness belongs to a specific group
     *
     * @param string $reference
     * @param string $group
     * @return bool
     */
    public static function belongsToGroup($reference, $group)
    {
        return self::where('agribusiness_reference', $reference)
            ->where('delegation_group', $group)
            ->exists();
    }

    /**
     * Get the sealed ranges for this agribusiness delegation mapping.
     */
    public function sealedRanges()
    {
        return $this->hasMany(AgribusinessSealedRange::class);
    }
}
