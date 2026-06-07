<?php
/**
 * Promo Scheduler — dry-run campaign evaluator
 *
 * Safe, standalone helper for your project. It does NOT modify any existing
 * tables by default; it only reads campaigns and prints a human-friendly
 * decision explanation. If `database.php` is present it will reuse the
 * connection; otherwise it will fall back to a local JSON file named
 * `campaigns.json` (if available).
 *
 * Usage (dry-run):
 *   php promo_scheduler.php --customer="Alice" --type=REGULAR --amount=120
 *
 * To apply the decision to the DB (writes): add `--commit` (use with caution):
 *   php promo_scheduler.php --customer="Alice" --type=REGULAR --amount=120 --commit
 */

// Helper to print and exit with a friendly message.
function die_msg($msg) {
    fwrite(STDOUT, $msg . PHP_EOL);
    exit(0);
}

// Basic CLI args parser for our needs
$opts = getopt('', ['customer::', 'type::', 'amount::', 'commit::']);

$customerName = isset($opts['customer']) ? $opts['customer'] : 'CLI Customer';
$customerType = isset($opts['type']) ? strtoupper($opts['type']) : 'REGULAR';
$amount = isset($opts['amount']) ? floatval($opts['amount']) : 0.0;
$shouldCommit = array_key_exists('commit', $opts);

// Try to load DB connection if available
$conn = null;
if (file_exists(__DIR__ . '/database.php')) {
    require_once __DIR__ . '/database.php';
    if (isset($conn) && $conn) {
        // $conn available from database.php
    } else {
        $conn = null;
    }
}

// Load campaigns either from DB or local JSON fallback
function load_campaigns($conn) {
    $campaigns = [];
    if ($conn) {
        $res = mysqli_query($conn, "SELECT * FROM campaigns WHERE status = 'ACTIVE'");
        if ($res) {
            while ($row = mysqli_fetch_assoc($res)) {
                $campaigns[] = $row;
            }
        }
    } else {
        $jsonPath = __DIR__ . '/campaigns.json';
        if (file_exists($jsonPath)) {
            $raw = file_get_contents($jsonPath);
            $campaigns = json_decode($raw, true) ?: [];
        }
    }
    return $campaigns;
}

function pick_best_campaign($campaigns, $customerType, $amount) {
    $eligible = [];
    foreach ($campaigns as $c) {
        // Normalize keys that may come from DB
        $type = isset($c['customer_type']) ? strtoupper($c['customer_type']) : (isset($c['type']) ? strtoupper($c['type']) : 'REGULAR');
        $minOrder = floatval(isset($c['min_order_amount']) ? $c['min_order_amount'] : (isset($c['min_amount']) ? $c['min_amount'] : 0));
        $priority = intval(isset($c['priority']) ? $c['priority'] : 0);
        $discount = floatval(isset($c['discount_value']) ? $c['discount_value'] : (isset($c['discount']) ? $c['discount'] : 0));
        $currentUsage = intval(isset($c['current_usage']) ? $c['current_usage'] : (isset($c['uses']) ? $c['uses'] : 0));
        $maxUsage = intval(isset($c['max_usage']) ? $c['max_usage'] : (isset($c['max']) ? $c['max'] : 0));

        if (($type === $customerType || $type === 'ALL') && $amount >= $minOrder && ($maxUsage === 0 || $currentUsage < $maxUsage)) {
            $eligible[] = [
                'campaign' => $c,
                'priority' => $priority,
                'discount' => $discount,
            ];
        }
    }

    if (count($eligible) === 0) return null;

    // Sort by priority desc, then discount desc
    usort($eligible, function($a, $b) {
        if ($a['priority'] === $b['priority']) {
            return $b['discount'] <=> $a['discount'];
        }
        return $b['priority'] <=> $a['priority'];
    });

    return $eligible[0]['campaign'];
}

$campaigns = load_campaigns($conn);
if (count($campaigns) === 0) {
    die_msg("No campaigns found. Add campaigns to your DB or create campaigns.json in the project root.");
}

$selected = pick_best_campaign($campaigns, $customerType, $amount);

// Human-like summary
fwrite(STDOUT, "\nPromo Scheduler — Dry-run evaluation\n");
fwrite(STDOUT, "Customer: {$customerName} ({$customerType})\n");
fwrite(STDOUT, sprintf("Order amount: $%.2f\n\n", $amount));

if (!$selected) {
    fwrite(STDOUT, "No eligible campaign found for this order.\n");
    exit(0);
}

$name = isset($selected['name']) ? $selected['name'] : (isset($selected['campaign_name']) ? $selected['campaign_name'] : 'Unnamed');
$discount = isset($selected['discount_value']) ? $selected['discount_value'] : (isset($selected['discount']) ? $selected['discount'] : 0);
$reason = [];
$reason[] = "Matches customer type ({$selected['customer_type']})";
$reason[] = "Meets minimum order ({$selected['min_order_amount']})";
$reason[] = "Priority: " . (isset($selected['priority']) ? $selected['priority'] : 'N/A');

fwrite(STDOUT, "Selected Campaign: {$name}\n");
fwrite(STDOUT, "Discount: {$discount}%\n");
fwrite(STDOUT, "Decision reason: " . implode(' | ', $reason) . "\n\n");

if ($shouldCommit) {
    if (!$conn) {
        fwrite(STDOUT, "Cannot commit: no database connection available.\n");
        exit(1);
    }
    // Example commit: increment campaign usage and insert an audit row
    $campaignId = intval($selected['id']);
    if ($campaignId > 0) {
        $stmt = mysqli_prepare($conn, "UPDATE campaigns SET current_usage = current_usage + 1 WHERE id = ?");
        mysqli_stmt_bind_param($stmt, 'i', $campaignId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        $auditStmt = mysqli_prepare($conn, "INSERT INTO evaluation_history (order_id, campaign_name, discount_applied, allocation_reason) VALUES (?, ?, ?, ?)");
        $dummyOrderId = 0; // CLI-run has no order id; set 0 or wire up to your order workflow
        $allocationReason = implode(' | ', $reason);
        mysqli_stmt_bind_param($auditStmt, 'isds', $dummyOrderId, $name, $discount, $allocationReason);
        mysqli_stmt_execute($auditStmt);
        mysqli_stmt_close($auditStmt);

        fwrite(STDOUT, "Committed: usage incremented and audit row created (order_id=0).\n");
    } else {
        fwrite(STDOUT, "Selected campaign has no numeric id; skipping commit.\n");
    }
} else {
    fwrite(STDOUT, "Dry-run only: no database changes were made. To apply, re-run with --commit.\n");
}

return 0;

?>
