<?php

namespace App\Console\Commands;

use App\Models\Chargement;
use App\Models\ChargementItem;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RemoveDuplicateChargementItems extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'chargement:remove-duplicates {reference : The chargement reference}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Remove duplicate items from a chargement based on sealed_id and weight';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $reference = $this->argument('reference');

        // Find the chargement by reference
        $chargement = Chargement::where('reference', $reference)->first();

        if (!$chargement) {
            $this->error("Chargement with reference '{$reference}' not found.");
            return 1;
        }

        $this->info("Processing Chargement: {$chargement->reference}");
        $this->info("Chargement ID: {$chargement->id}");

        // Get all chargement items
        $items = $chargement->chargementItems()->with('sealed')->get();

        if ($items->isEmpty()) {
            $this->warn("No items found in this chargement.");
            return 0;
        }

        $this->info("Total items in chargement: {$items->count()}");

        // Group items by sealed_id and weight to find duplicates
        $grouped = $items->groupBy(function ($item) {
            return $item->sealed_id . '_' . $item->weight;
        });

        $duplicatesFound = 0;
        $itemsRemoved = 0;

        DB::beginTransaction();

        try {
            foreach ($grouped as $key => $group) {
                if ($group->count() > 1) {
                    $duplicatesFound++;

                    // Get sealed_id and weight from the first item
                    $firstItem = $group->first();
                    $sealedId = $firstItem->sealed_id;
                    $weight = $firstItem->weight;
                    $code = $firstItem->sealed ? $firstItem->sealed->code : 'N/A';

                    $this->warn("\nDuplicate found:");
                    $this->line("  Sealed Code: {$code}");
                    $this->line("  Sealed ID: {$sealedId}");
                    $this->line("  Weight: {$weight} kg");
                    $this->line("  Occurrences: {$group->count()}");

                    // Keep the first item, remove the rest
                    $toKeep = $group->first();
                    $toRemove = $group->skip(1);

                    $this->line("  Keeping item ID: {$toKeep->id} (Created: {$toKeep->created_at})");

                    foreach ($toRemove as $item) {
                        $this->line("  Removing item ID: {$item->id} (Created: {$item->created_at})");

                        // Log the deletion
                        Log::info("Removing duplicate chargement item", [
                            'chargement_reference' => $reference,
                            'chargement_id' => $chargement->id,
                            'item_id' => $item->id,
                            'sealed_id' => $sealedId,
                            'sealed_code' => $code,
                            'weight' => $weight,
                            'kept_item_id' => $toKeep->id,
                        ]);

                        $item->delete();
                        $itemsRemoved++;
                    }
                }
            }

            if ($duplicatesFound === 0) {
                $this->info("\nNo duplicates found. All items are unique.");
                DB::rollBack();
                return 0;
            }

            // Show summary and ask for confirmation
            $this->newLine();
            $this->info("=== Summary ===");
            $this->info("Duplicate groups found: {$duplicatesFound}");
            $this->info("Items to be removed: {$itemsRemoved}");
            $this->info("Items to be kept: " . ($items->count() - $itemsRemoved));

            if ($this->confirm('Do you want to proceed with removing these duplicate items?', true)) {
                DB::commit();
                $this->newLine();
                $this->info("✓ Successfully removed {$itemsRemoved} duplicate items from chargement {$reference}");

                // Log the successful operation
                Log::info("Duplicate chargement items removed", [
                    'chargement_reference' => $reference,
                    'chargement_id' => $chargement->id,
                    'duplicates_found' => $duplicatesFound,
                    'items_removed' => $itemsRemoved,
                ]);

                return 0;
            } else {
                DB::rollBack();
                $this->warn("Operation cancelled. No items were removed.");
                return 0;
            }

        } catch (\Exception $e) {
            DB::rollBack();
            $this->error("Error occurred: " . $e->getMessage());
            Log::error("Error removing duplicate chargement items", [
                'chargement_reference' => $reference,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return 1;
        }
    }
}
