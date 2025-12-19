# Speculation "Tout" Issue Analysis and Resolution

## Problem Description

When a user selects "TOUT" (all) from the speculation dropdown on the dashboard, the statistics are not calculated for all speculations but only for the last/first active speculation. This affects the following dashboard statistics:

- PRODUITS (Total Weight Purchased)
- Nombre de sacs (Number of Bags)
- Total acheté du jour (Total Purchased Today)
- Total acheté du mois (Total Purchased This Month)
- Nombre de transactions (Number of Transactions)
- Pourcentage acheté / Quantité attendue (Percentage Purchased / Expected Quantity)

## Root Cause Analysis

The issue is in the `StatsController.php` file. Specifically in the `calculateTotalPurchaseWeight()` method (and likely other similar methods), when `speculation_id` is 'tout', the code only considers the first active year instead of all active years.

### Problematic Code (in calculateTotalPurchaseWeight method):
```php
} else {
    // Get first active year, or fallback to Cacao
    $activeYear = Year::where('state', 1)->first();

    if (!$activeYear) {
        // Fallback: Try to get Cacao campaign
        $cacaoSpeculation = Speculation::where('speculation_name', 'Cacao')->first();
        if ($cacaoSpeculation) {
            $activeYear = Year::where('speculation_id', $cacaoSpeculation->id)->where('state', 1)->first();
        }

        if (!$activeYear) {
            return response()->json(['result' => '0.000']);
        }
    }

    $this->year = $activeYear->id;
    $speculationCondition = 'AND year_id = ?';
    $params[] = $this->year;
}
```

The code uses `Year::where('state', 1)->first()` which only gets the first active year, instead of collecting data from all active years.

### Correct Code Pattern (in calculateTotalPurchase method):
```php
if ($speculation_id == 'tout') {
    $years = Year::where('state', 1)->pluck('id')->toArray();
} else {
    $years = Year::where('speculation_id', $speculation_id)->where('state', 1)->get()->first()->id;
}
```

## Affected Methods

The following methods in `StatsController.php` likely have the same issue:

1. `calculateTotalPurchaseWeight()` - PRODUITS (Total Weight)
2. `calculateTotalnumberBags()` - Nombre de sacs
3. `calculateTotalPurchases()` - Nombre de transactions
4. `calculateTotalPurchasesDay()` - Total acheté du jour
5. `calculateTotalPurchasesMonth()` - Total acheté du mois
6. `calculateAchatAttendue()` - Pourcentage acheté / Quantité attendue

## Solution

### For calculateTotalPurchaseWeight method:

Replace the problematic code with logic that handles all active years when "tout" is selected:

```php
if ($speculation_id !== 'tout') {
    // Keep existing logic for specific speculation
    // ...
} else {
    // Handle all active years when 'tout' is selected
    $activeYears = Year::where('state', 1)->pluck('id')->toArray();
    
    if (empty($activeYears)) {
        // Fallback: Try to get Cacao campaign
        $cacaoSpeculation = Speculation::where('speculation_name', 'Cacao')->first();
        if ($cacaoSpeculation) {
            $cacaoYear = Year::where('speculation_id', $cacaoSpeculation->id)->where('state', 1)->first();
            if ($cacaoYear) {
                $activeYears = [$cacaoYear->id];
            }
        }
        
        if (empty($activeYears)) {
            return response()->json(['result' => '0.000']);
        }
    }

    // Build query to include all active years
    $yearPlaceholders = str_repeat('?,', count($activeYears) - 1) . '?';
    $speculationCondition = "AND purchases.year_id IN ($yearPlaceholders)";
    $params = array_merge($params, $activeYears);
    
    // Also need to update the query building logic to handle IN clause properly
}
```

### Alternative Approach (Recommended):

Modify the database queries to use a relationship with multiple years:

```php
if ($speculation_id !== 'tout') {
    // Existing logic for specific speculation
    $activeYear = Year::where('speculation_id', $speculation_id)->where('state', 1)->first();
    if (!$activeYear) {
        return response()->json(['result' => '0.000']);
    }
    $this->year_id = $activeYear->id;
    $speculationCondition = 'AND years.speculation_id = ? and year_id = ?';
    $params[] = $activeYear->speculation_id;
    $params[] = $this->year_id;
} else {
    // Handle all active years
    $activeYears = Year::where('state', 1)->pluck('id')->toArray();
    if (empty($activeYears)) {
        return response()->json(['result' => '0.000']);
    }
    
    // For the query, we'll join with years table and filter by active years
    $yearPlaceholders = implode(',', array_fill(0, count($activeYears), '?'));
    $speculationCondition = "AND years.id IN ($yearPlaceholders)";
    $params = array_merge($params, $activeYears);
}
```

## Implementation Steps

1. Update the `calculateTotalPurchaseWeight()` method in `StatsController.php`
2. Update all other affected methods that have the same pattern
3. Test the changes to ensure all statistics work correctly when "TOUT" is selected
4. Verify that individual speculation selections still work correctly

## Impact

After implementing the fix:
- When "TOUT" is selected, dashboard statistics will show aggregated data from all active speculations
- When a specific speculation is selected, statistics will show data for that specific speculation only
- All dashboard components (PRODUITS, Nombre de sacs, Total acheté, etc.) will display correct aggregated data when "TOUT" is selected