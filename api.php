<?php
session_start();
header('Content-Type: application/json');
if (!isset($_SESSION["user"])) {
    http_response_code(401);
    echo json_encode(["success" => false, "message" => "Unauthorized"]);
    exit;
}
require_once "database.php";

$requestBody = file_get_contents('php://input');
$data = json_decode($requestBody, true);
if (!is_array($data)) {
    $data = $_POST;
}
$action = isset($data['action']) ? $data['action'] : '';

function jsonResponse($payload, $code = 200) {
    http_response_code($code);
    echo json_encode($payload);
    exit;
}

function collectRows($result) {
    $rows = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }
    return $rows;
}

function refreshCampaignStates($conn) {
    mysqli_query($conn, "UPDATE campaigns SET status = 'INACTIVE' WHERE status = 'ACTIVE' AND current_usage >= max_usage");
}

function getDashboard($conn) {
    refreshCampaignStates($conn);
    $campaigns = collectRows(mysqli_query($conn, "SELECT * FROM campaigns ORDER BY id DESC"));
    $orders = collectRows(mysqli_query($conn, "SELECT * FROM orders ORDER BY id DESC"));
    $audit = collectRows(mysqli_query($conn, "SELECT eh.*, o.customer_name FROM evaluation_history eh LEFT JOIN orders o ON eh.order_id = o.id ORDER BY eh.evaluation_timestamp DESC LIMIT 25"));
    $total_allocations = intval(mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS count FROM evaluation_history"))['count']);
    $active_campaigns = intval(mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS count FROM campaigns WHERE status = 'ACTIVE'"))['count']);
    $maxed_campaigns = intval(mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS count FROM campaigns WHERE current_usage >= max_usage"))['count']);
    $top_campaigns = collectRows(mysqli_query($conn, "SELECT winning_campaign, COUNT(*) AS uses, AVG(discount_applied) AS avg_discount FROM orders WHERE winning_campaign IS NOT NULL AND winning_campaign <> '' GROUP BY winning_campaign ORDER BY uses DESC"));
    return [
        'success' => true,
        'campaigns' => $campaigns,
        'orders' => $orders,
        'audit' => $audit,
        'summary' => [
            'total_allocations' => $total_allocations,
            'active_campaigns' => $active_campaigns,
            'maxed_campaigns' => $maxed_campaigns,
            'top_campaigns' => $top_campaigns,
        ],
    ];
}

function validateCampaignPayload($data) {
    $name = trim($data['name'] ?? '');
    $customer_type = trim($data['customer_type'] ?? '');
    $min_order_amount = isset($data['min_order_amount']) ? floatval($data['min_order_amount']) : null;
    $priority = isset($data['priority']) ? intval($data['priority']) : null;
    $discount_value = isset($data['discount_value']) ? floatval($data['discount_value']) : null;
    $max_usage = isset($data['max_usage']) ? intval($data['max_usage']) : null;
    if ($name === '' || $customer_type === '' || $min_order_amount === null || $priority === null || $discount_value === null || $max_usage === null) {
        return [false, 'Missing required campaign fields.'];
    }
    if ($max_usage < 1) {
        return [false, 'Maximum usage must be at least 1.'];
    }
    return [true, [
        'name' => $name,
        'customer_type' => $customer_type,
        'min_order_amount' => $min_order_amount,
        'priority' => $priority,
        'discount_value' => $discount_value,
        'max_usage' => $max_usage,
    ]];
}

function handleCreateCampaign($conn, $data) {
    list($valid, $payload) = validateCampaignPayload($data);
    if (!$valid) {
        return [false, $payload];
    }
    $stmt = mysqli_prepare($conn, "INSERT INTO campaigns (name, customer_type, min_order_amount, priority, discount_value, max_usage, current_usage, status) VALUES (?, ?, ?, ?, ?, ?, 0, 'ACTIVE')");
    mysqli_stmt_bind_param($stmt, "ssdidii", $payload['name'], $payload['customer_type'], $payload['min_order_amount'], $payload['priority'], $payload['discount_value'], $payload['max_usage']);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    return [true, 'Campaign created successfully.'];
}

function handleToggleCampaign($conn, $data) {
    $campaign_id = isset($data['campaign_id']) ? intval($data['campaign_id']) : 0;
    $current_status = trim($data['current_status'] ?? '');
    if ($campaign_id <= 0 || ($current_status !== 'ACTIVE' && $current_status !== 'INACTIVE')) {
        return [false, 'Invalid campaign toggle request.'];
    }
    $new_status = $current_status === 'ACTIVE' ? 'INACTIVE' : 'ACTIVE';
    $stmt = mysqli_prepare($conn, "UPDATE campaigns SET status = CASE WHEN current_usage >= max_usage THEN 'INACTIVE' ELSE ? END WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "si", $new_status, $campaign_id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    return [true, 'Campaign status updated.'];
}

function handleSubmitOrder($conn, $data) {
    $customer_name = trim($data['customer_name'] ?? '');
    $customer_type = trim($data['customer_type'] ?? '');
    $order_amount = isset($data['order_amount']) ? floatval($data['order_amount']) : null;
    if ($customer_name === '' || $customer_type === '' || $order_amount === null) {
        return [false, 'Missing required order fields.', null];
    }
    refreshCampaignStates($conn);
    $campaigns = collectRows(mysqli_query($conn, "SELECT * FROM campaigns"));
    $matching_campaigns = [];
    $rejected_campaigns = [];
    foreach ($campaigns as $campaign) {
        if ($campaign['status'] !== 'ACTIVE') {
            continue;
        }
        if ($campaign['customer_type'] !== $customer_type) {
            $rejected_campaigns[] = ['name' => $campaign['name'], 'reason' => 'Customer type mismatch'];
            continue;
        }
        if ($campaign['current_usage'] >= $campaign['max_usage']) {
            $rejected_campaigns[] = ['name' => $campaign['name'], 'reason' => 'Usage limit reached'];
            continue;
        }
        if ($order_amount < $campaign['min_order_amount']) {
            $rejected_campaigns[] = ['name' => $campaign['name'], 'reason' => 'Minimum order amount not satisfied'];
            continue;
        }
        $matching_campaigns[] = $campaign;
    }
    $winning_campaign = null;
    $decision_reason = 'No eligible campaigns found for this order.';
    $final_discount = 0.00;
    if (count($matching_campaigns) > 0) {
        usort($matching_campaigns, function($a, $b) {
            if ($a['priority'] != $b['priority']) {
                return $b['priority'] - $a['priority'];
            }
            if ($a['discount_value'] != $b['discount_value']) {
                return ($b['discount_value'] > $a['discount_value']) ? 1 : -1;
            }
            return strcmp($a['name'], $b['name']);
        });
        $winning_campaign = $matching_campaigns[0];
        $final_discount = floatval($winning_campaign['discount_value']);
        if ($winning_campaign['priority'] > (isset($matching_campaigns[1]) ? $matching_campaigns[1]['priority'] : -1)) {
            $decision_reason = 'Highest priority among all eligible campaigns.';
        } elseif (isset($matching_campaigns[1]) && $winning_campaign['discount_value'] > $matching_campaigns[1]['discount_value']) {
            $decision_reason = 'Highest discount value among campaigns with tied priority.';
        } else {
            $decision_reason = 'Alphabetically smaller campaign name broke the priority and discount tie.';
        }
        $camp_id = $winning_campaign['id'];
        $updateStmt = mysqli_prepare($conn, "UPDATE campaigns SET current_usage = current_usage + 1, status = CASE WHEN current_usage + 1 >= max_usage THEN 'INACTIVE' ELSE status END WHERE id = ?");
        mysqli_stmt_bind_param($updateStmt, "i", $camp_id);
        mysqli_stmt_execute($updateStmt);
        mysqli_stmt_close($updateStmt);
    }
    $win_name = $winning_campaign ? $winning_campaign['name'] : '';
    $stmt = mysqli_prepare($conn, "INSERT INTO orders (customer_name, customer_type, order_amount, winning_campaign, discount_applied, decision_reason) VALUES (?, ?, ?, ?, ?, ?)");
    mysqli_stmt_bind_param($stmt, "ssdsds", $customer_name, $customer_type, $order_amount, $win_name, $final_discount, $decision_reason);
    mysqli_stmt_execute($stmt);
    $order_id = mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);
    $auditStmt = mysqli_prepare($conn, "INSERT INTO evaluation_history (order_id, campaign_name, discount_applied, allocation_reason) VALUES (?, ?, ?, ?)");
    mysqli_stmt_bind_param($auditStmt, "isds", $order_id, $win_name, $final_discount, $decision_reason);
    mysqli_stmt_execute($auditStmt);
    mysqli_stmt_close($auditStmt);
    return [true, 'Order processed successfully.', [
        'winning_campaign' => $win_name,
        'final_discount' => $final_discount,
        'decision_reason' => $decision_reason,
        'matching_campaigns' => $matching_campaigns,
        'rejected_campaigns' => $rejected_campaigns,
    ]];
}

switch ($action) {
    case 'refresh_dashboard':
        jsonResponse(getDashboard($conn));
        break;
    case 'create_campaign':
        list($success, $message) = handleCreateCampaign($conn, $data);
        if (!$success) {
            jsonResponse(['success' => false, 'message' => $message]);
        }
        jsonResponse(array_merge(['success' => true, 'message' => $message], getDashboard($conn)));
        break;
    case 'toggle_campaign':
        list($success, $message) = handleToggleCampaign($conn, $data);
        if (!$success) {
            jsonResponse(['success' => false, 'message' => $message]);
        }
        jsonResponse(array_merge(['success' => true, 'message' => $message], getDashboard($conn)));
        break;
    case 'submit_order':
        list($success, $message, $result) = handleSubmitOrder($conn, $data);
        if (!$success) {
            jsonResponse(['success' => false, 'message' => $message]);
        }
        $dashboard = getDashboard($conn);
        $dashboard['success'] = true;
        $dashboard['message'] = $message;
        $dashboard['result'] = $result;
        jsonResponse($dashboard);
        break;
    default:
        jsonResponse(['success' => false, 'message' => 'Invalid action request.'], 400);
}
