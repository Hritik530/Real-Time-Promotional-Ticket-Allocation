<?php
header("Content-Type: application/json");
require_once "database.php";

mysqli_query($conn, "UPDATE campaigns SET status = 'INACTIVE' WHERE status = 'ACTIVE' AND current_usage >= max_usage");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    echo json_encode(["error" => "Invalid requests method context framework"]);
    die();
}

$input = json_decode(file_get_contents("php://input"), true);

if (!isset($input["customer_name"]) || !isset($input["customer_type"]) || !isset($input["order_amount"])) {
    echo json_encode(["error" => "Missing required standard payloads components parameters"]);
    die();
}

$customer_name = $input["customer_name"];
$customer_type = $input["customer_type"];
$order_amount = floatval($input["order_amount"]);

$campaigns_query = mysqli_query($conn, "SELECT * FROM campaigns");
$all_campaigns = [];
while ($row = mysqli_fetch_assoc($campaigns_query)) {
    $all_campaigns[] = $row;
}

$matching_campaigns = [];
$rejected_campaigns = [];

foreach ($all_campaigns as $campaign) {
    if ($campaign["status"] !== "ACTIVE") {
        continue;
    }
    
    if ($campaign["customer_type"] !== $customer_type) {
        $rejected_campaigns[] = [
            "campaign_name" => $campaign["name"],
            "reason" => "Customer type mismatch"
        ];
        continue;
    }
    
    if ($campaign["current_usage"] >= $campaign["max_usage"]) {
        $rejected_campaigns[] = [
            "campaign_name" => $campaign["name"],
            "reason" => "Usage limit reached"
        ];
        continue;
    }
    
    if ($order_amount < $campaign["min_order_amount"]) {
        $rejected_campaigns[] = [
            "campaign_name" => $campaign["name"],
            "reason" => "Minimum order amount not satisfied"
        ];
        continue;
    }
    
    $matching_campaigns[] = $campaign;
}

$winning_campaign = null;
$decision_reason = "No eligible campaigns found for this order.";
$final_discount = 0.00;

if (count($matching_campaigns) > 0) {
    usort($matching_campaigns, function($a, $b) {
        if ($a["priority"] != $b["priority"]) {
            return $b["priority"] - $a["priority"];
        }
        if ($a["discount_value"] != $b["discount_value"]) {
            return ($b["discount_value"] > $a["discount_value"]) ? 1 : -1;
        }
        return strcmp($a["name"], $b["name"]);
    });
    
    $winning_campaign = $matching_campaigns[0];
    $final_discount = floatval($winning_campaign["discount_value"]);
    
    if ($winning_campaign["priority"] > (isset($matching_campaigns[1]) ? $matching_campaigns[1]["priority"] : -1)) {
        $decision_reason = "Highest priority among all eligible campaigns.";
    } elseif (isset($matching_campaigns[1]) && $winning_campaign["discount_value"] > $matching_campaigns[1]["discount_value"]) {
        $decision_reason = "Highest discount value among campaigns with tied priority.";
    } else {
        $decision_reason = "Alphabetically smaller campaign name broke the priority and discount tie.";
    }
    
    $camp_id = $winning_campaign["id"];
    $updateStmt = mysqli_prepare($conn, "UPDATE campaigns SET current_usage = current_usage + 1, status = CASE WHEN current_usage + 1 >= max_usage THEN 'INACTIVE' ELSE status END WHERE id = ?");
    mysqli_stmt_bind_param($updateStmt, "i", $camp_id);
    mysqli_stmt_execute($updateStmt);
    mysqli_stmt_close($updateStmt);
}

$win_name = $winning_campaign ? $winning_campaign["name"] : "";
$stmt = mysqli_prepare($conn, "INSERT INTO orders (customer_name, customer_type, order_amount, winning_campaign, discount_applied, decision_reason) VALUES (?, ?, ?, ?, ?, ?)");
mysqli_stmt_bind_param($stmt, "ssdsds", $customer_name, $customer_type, $order_amount, $win_name, $final_discount, $decision_reason);
mysqli_stmt_execute($stmt);
$order_id = mysqli_insert_id($conn);
mysqli_stmt_close($stmt);

$auditStmt = mysqli_prepare($conn, "INSERT INTO evaluation_history (order_id, campaign_name, discount_applied, allocation_reason) VALUES (?, ?, ?, ?)");
mysqli_stmt_bind_param($auditStmt, "isds", $order_id, $win_name, $final_discount, $decision_reason);
mysqli_stmt_execute($auditStmt);
mysqli_stmt_close($auditStmt);

$cleaned_matching = [];
foreach($matching_campaigns as $mc) {
    $cleaned_matching[] = $mc["name"];
}

echo json_encode([
    "Winning Campaign" => $win_name,
    "Final Discount" => $final_discount . "%",
    "Applied Discount Value" => $final_discount,
    "Matching Campaigns" => $cleaned_matching,
    "Rejected Campaigns" => $rejected_campaigns,
    "Decision Reason" => $decision_reason
]);
?>