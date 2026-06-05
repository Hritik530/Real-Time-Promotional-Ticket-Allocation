<?php
session_start();
if (!isset($_SESSION["user"])) {
   header("Location: login.php");
   die();
}
require_once "database.php";

$logged_in_user_name = "";
$userId = intval($_SESSION["user"]);
if ($userId > 0) {
    $userStmt = mysqli_prepare($conn, "SELECT full_name FROM users WHERE id = ?");
    mysqli_stmt_bind_param($userStmt, "i", $userId);
    mysqli_stmt_execute($userStmt);
    mysqli_stmt_bind_result($userStmt, $logged_in_user_name);
    mysqli_stmt_fetch($userStmt);
    mysqli_stmt_close($userStmt);
}

$campaigns_list = mysqli_query($conn, "SELECT * FROM campaigns ORDER BY id DESC");
$orders_list = mysqli_query($conn, "SELECT * FROM orders ORDER BY id DESC");
$evaluation_history_list = mysqli_query($conn, "SELECT eh.*, o.customer_name FROM evaluation_history eh LEFT JOIN orders o ON eh.order_id = o.id ORDER BY eh.evaluation_timestamp DESC LIMIT 25");
$total_allocations = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS count FROM evaluation_history"))["count"];
$active_campaigns = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS count FROM campaigns WHERE status = 'ACTIVE'"))["count"];
$maxed_campaigns = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS count FROM campaigns WHERE current_usage >= max_usage"))["count"];
$top_campaigns = mysqli_query($conn, "SELECT winning_campaign, COUNT(*) AS uses, AVG(discount_applied) AS avg_discount FROM orders WHERE winning_campaign IS NOT NULL AND winning_campaign <> '' GROUP BY winning_campaign ORDER BY uses DESC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Campaign Management & Portal</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="container-fluid px-5 py-4">
        <div class="portal-header">
            <div>
                <h1>Campaign Management & Portal Workspace</h1>
            </div>
            <a href="logout.php" class="btn btn-warning">Logout</a>
        </div>

        <div id="alert-container"></div>

        <div id="evaluation-result-card" class="card border-primary mb-4 result-card d-none">
            <div class="card-header bg-primary text-white">
                <strong>✓ Backend Engine Allocation Result</strong>
            </div>
            <div class="card-body">
                <div style="display: flex; justify-content: space-between; flex-wrap: wrap; gap: 20px;">
                    <div>
                        <h6 style="color: #2c3e50; margin-bottom: 10px;">Selected Campaign</h6>
                        <p id="selected-campaign" style="font-size: 18px; font-weight: 700; color: #27ae60;">None</p>
                    </div>
                    <div>
                        <h6 style="color: #2c3e50; margin-bottom: 10px;">Discount Applied</h6>
                        <p id="discount-applied" style="font-size: 18px; font-weight: 700; color: #3498db;">0.00%</p>
                    </div>
                </div>
                <div style="margin-top: 20px; padding-top: 20px; border-top: 2px solid #ecf0f1;">
                    <p id="decision-reason" style="color: #555; font-style: italic;"><strong>Decision Logic:</strong> Waiting for evaluation.</p>
                </div>
                <h6 class="mt-4" style="color: #2c3e50; border-bottom: 2px solid #3498db; padding-bottom: 8px;">Matching Eligible Campaigns</h6>
                <ul id="matching-campaigns-list" style="margin-top: 12px;"><li style='color: #95a5a6;'>None</li></ul>
                <h6 class="mt-3" style="color: #2c3e50; border-bottom: 2px solid #e74c3c; padding-bottom: 8px;">Rejected Infrastructure Campaigns</h6>
                <ul id="rejected-campaigns-list" style="margin-top: 12px;"><li style='color: #95a5a6;'>None</li></ul>
            </div>
        </div>

        <div class="row">
            <div class="col-md-6">
                <div class="card mb-4">
                    <div class="card-header" style="background: linear-gradient(135deg, #27ae60 0%, #229954 100%); color: white;">
                        <strong>🛒 Customer Portal - Create Order</strong>
                    </div>
                    <div class="card-body">
                        <form id="create-order-form">
                            <div class="mb-3">
                                <label class="form-label">Customer Name</label>
                                <input id="customer-name" type="text" name="customer_name" class="form-control" placeholder="Enter customer name" value="<?php echo htmlspecialchars($logged_in_user_name); ?>" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Customer Type</label>
                                <select id="customer-type" name="customer_type" class="form-select">
                                    <option value="REGULAR">REGULAR</option>
                                    <option value="PREMIUM">PREMIUM</option>
                                    <option value="VIP">VIP</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Order Amount ($)</label>
                                <input id="order-amount" type="number" step="0.01" name="order_amount" class="form-control" placeholder="0.00" required>
                            </div>
                            <button type="submit" class="btn btn-success w-100">Submit Order & Evaluate</button>
                        </form>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card mb-4">
                    <div class="card-header" style="background: linear-gradient(135deg, #3498db 0%, #2980b9 100%); color: white;">
                        <strong>⚙️ Admin Portal - Configuration Engine</strong>
                    </div>
                    <div class="card-body">
                        <form id="create-campaign-form">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Campaign Name</label>
                                    <input id="campaign-name" type="text" name="name" class="form-control" placeholder="Campaign name" required>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Target Customer Type</label>
                                    <select id="campaign-customer-type" name="customer_type" class="form-select">
                                        <option value="REGULAR">REGULAR</option>
                                        <option value="PREMIUM">PREMIUM</option>
                                        <option value="VIP">VIP</option>
                                    </select>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Min Order Amount Required ($)</label>
                                    <input id="campaign-min-order" type="number" step="0.01" name="min_order_amount" class="form-control" placeholder="0.00" required>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Priority Tier</label>
                                    <input id="campaign-priority" type="number" name="priority" class="form-control" placeholder="1-100" required>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Discount Value (%)</label>
                                    <input id="campaign-discount" type="number" step="0.01" name="discount_value" class="form-control" placeholder="0.00" required>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Maximum Usage Limit</label>
                                    <input id="campaign-max-usage" type="number" name="max_usage" class="form-control" placeholder="Number of uses" required>
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary w-100">Add Strategy Rules</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
        <hr class="my-4">
        <h3 class="mb-3">📊 System Strategy Campaign List</h3>
        <div class="table-responsive mb-5">
            <table class="table table-bordered table-striped">
                <thead>
                    <tr>
                        <th>Campaign Name</th>
                        <th>Type</th>
                        <th>Min Amount</th>
                        <th>Priority</th>
                        <th>Discount Value</th>
                        <th>Usage State</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody id="campaigns-table-body">
                    <?php while ($camp = mysqli_fetch_assoc($campaigns_list)): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($camp["name"]); ?></td>
                            <td><?php echo htmlspecialchars($camp["customer_type"]); ?></td>
                            <td>$<?php echo htmlspecialchars($camp["min_order_amount"]); ?></td>
                            <td><?php echo htmlspecialchars($camp["priority"]); ?></td>
                            <td><?php echo htmlspecialchars($camp["discount_value"]); ?>%</td>
                            <td><?php echo htmlspecialchars($camp["current_usage"]); ?> / <?php echo htmlspecialchars($camp["max_usage"]); ?></td>
                            <td>
                                <span class="badge <?php echo $camp["status"] === "ACTIVE" ? 'bg-success' : 'bg-danger'; ?>">
                                    <?php echo htmlspecialchars($camp["status"]); ?>
                                </span>
                            </td>
                            <td>
                                <button type="button" class="btn btn-sm toggle-campaign-btn <?php echo $camp["status"] === "ACTIVE" ? 'btn-danger' : 'btn-success'; ?>" data-campaign-id="<?php echo $camp["id"]; ?>" data-current-status="<?php echo $camp["status"]; ?>">
                                    <?php echo $camp["status"] === "ACTIVE" ? 'Deactivate' : 'Activate'; ?>
                                </button>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
        <h3 class="mb-3">📋 Processed Order Log</h3>
        <div class="table-responsive">
            <table class="table table-bordered table-hover">
                <thead class="table-dark">
                    <tr>
                        <th>ID</th>
                        <th>Customer Name</th>
                        <th>Customer Type</th>
                        <th>Order Value</th>
                        <th>Applied Campaign</th>
                        <th>Discount Value</th>
                        <th>Decision Reason Explanation</th>
                    </tr>
                </thead>
                <tbody id="orders-table-body">
                    <?php while ($ord = mysqli_fetch_assoc($orders_list)): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($ord["id"]); ?></td>
                            <td><?php echo htmlspecialchars($ord["customer_name"]); ?></td>
                            <td><?php echo htmlspecialchars($ord["customer_type"]); ?></td>
                            <td>$<?php echo htmlspecialchars($ord["order_amount"]); ?></td>
                            <td><?php echo $ord["winning_campaign"] ? htmlspecialchars($ord["winning_campaign"]) : '<span class="text-muted">None</span>'; ?></td>
                            <td><?php echo htmlspecialchars($ord["discount_applied"]); ?>%</td>
                            <td><small><?php echo htmlspecialchars($ord["decision_reason"]); ?></small></td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
        <hr class="my-4">
        <h3 class="mb-3">🧾 Allocation History Audit</h3>
        <div class="row mb-4">
            <div class="col-md-4">
                <div class="card border-secondary h-100">
                    <div class="card-body">
                        <h5>Audit Summary</h5>
                        <p>Total audit passes: <strong id="total-audit-count"><?php echo htmlspecialchars($total_allocations); ?></strong></p>
                        <p>Active campaigns: <strong id="active-campaigns-count"><?php echo htmlspecialchars($active_campaigns); ?></strong></p>
                        <p>Maxed-out campaigns: <strong id="maxed-campaigns-count"><?php echo htmlspecialchars($maxed_campaigns); ?></strong></p>
                    </div>
                </div>
            </div>
            <div class="col-md-8">
                <div class="card border-secondary h-100">
                    <div class="card-body">
                        <h5>Campaign Performance</h5>
                        <ul id="campaign-performance-list" class="list-group list-group-flush">
                            <?php if ($top_campaigns && mysqli_num_rows($top_campaigns) === 0): ?>
                                <li class="list-group-item text-muted">No allocations recorded yet.</li>
                            <?php endif; ?>
                            <?php while ($summary = $top_campaigns ? mysqli_fetch_assoc($top_campaigns) : null): ?>
                                <?php if (!$summary) break; ?>
                                <li class="list-group-item d-flex justify-content-between align-items-center">
                                    <?php echo htmlspecialchars($summary["winning_campaign"]); ?>
                                    <span class="badge bg-primary"><?php echo htmlspecialchars($summary["uses"]); ?> uses</span>
                                </li>
                            <?php endwhile; ?>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
        <div class="table-responsive mb-5">
            <table class="table table-bordered table-hover">
                <thead class="table-light">
                    <tr>
                        <th>Audit ID</th>
                        <th>Order ID</th>
                        <th>Customer</th>
                        <th>Campaign</th>
                        <th>Discount</th>
                        <th>Reason</th>
                        <th>Timestamp</th>
                    </tr>
                </thead>
                <tbody id="audit-table-body">
                    <?php while ($audit = mysqli_fetch_assoc($evaluation_history_list)): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($audit["id"]); ?></td>
                            <td><?php echo htmlspecialchars($audit["order_id"]); ?></td>
                            <td><?php echo htmlspecialchars($audit["customer_name"] ?: 'N/A'); ?></td>
                            <td><?php echo $audit["campaign_name"] ? htmlspecialchars($audit["campaign_name"]) : '<span class="text-muted">None</span>'; ?></td>
                            <td><?php echo htmlspecialchars($audit["discount_applied"]); ?>%</td>
                            <td><?php echo htmlspecialchars($audit["allocation_reason"]); ?></td>
                            <td><?php echo htmlspecialchars($audit["evaluation_timestamp"]); ?></td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
</body>
<script>
const apiEndpoint = 'api.php';
const alertContainer = document.getElementById('alert-container');
const campaignTableBody = document.getElementById('campaigns-table-body');
const ordersTableBody = document.getElementById('orders-table-body');
const auditTableBody = document.getElementById('audit-table-body');
const performanceList = document.getElementById('campaign-performance-list');
const totalAuditCount = document.getElementById('total-audit-count');
const activeCampaignsCount = document.getElementById('active-campaigns-count');
const maxedCampaignsCount = document.getElementById('maxed-campaigns-count');
const evaluationCard = document.getElementById('evaluation-result-card');
const selectedCampaignLabel = document.getElementById('selected-campaign');
const discountAppliedLabel = document.getElementById('discount-applied');
const decisionReasonLabel = document.getElementById('decision-reason');
const matchingCampaignsList = document.getElementById('matching-campaigns-list');
const rejectedCampaignsList = document.getElementById('rejected-campaigns-list');
const orderForm = document.getElementById('create-order-form');
const campaignForm = document.getElementById('create-campaign-form');

function escapeHtml(value) {
    if (value === null || value === undefined) {
        return '';
    }
    return String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function showAlert(message, type = 'success') {
    alertContainer.innerHTML = `
        <div class="alert alert-${type} alert-dismissible fade show" role="alert">
            ${escapeHtml(message)}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    `;
}

async function postJson(payload) {
    const response = await fetch(apiEndpoint, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify(payload)
    });
    return response.json();
}

function renderCampaigns(campaigns) {
    campaignTableBody.innerHTML = campaigns.map(camp => {
        const badgeClass = camp.status === 'ACTIVE' ? 'bg-success' : 'bg-danger';
        const buttonClass = camp.status === 'ACTIVE' ? 'btn-danger' : 'btn-success';
        const buttonLabel = camp.status === 'ACTIVE' ? 'Deactivate' : 'Activate';
        return `
            <tr>
                <td>${escapeHtml(camp.name)}</td>
                <td>${escapeHtml(camp.customer_type)}</td>
                <td>$${escapeHtml(camp.min_order_amount)}</td>
                <td>${escapeHtml(camp.priority)}</td>
                <td>${escapeHtml(camp.discount_value)}%</td>
                <td>${escapeHtml(camp.current_usage)} / ${escapeHtml(camp.max_usage)}</td>
                <td><span class="badge ${badgeClass}">${escapeHtml(camp.status)}</span></td>
                <td>
                    <button type="button" class="btn btn-sm ${buttonClass} toggle-campaign-btn" data-campaign-id="${escapeHtml(camp.id)}" data-current-status="${escapeHtml(camp.status)}">
                        ${escapeHtml(buttonLabel)}
                    </button>
                </td>
            </tr>
        `;
    }).join('');
}

function renderOrders(orders) {
    ordersTableBody.innerHTML = orders.map(ord => `
        <tr>
            <td>${escapeHtml(ord.id)}</td>
            <td>${escapeHtml(ord.customer_name)}</td>
            <td>${escapeHtml(ord.customer_type)}</td>
            <td>$${escapeHtml(ord.order_amount)}</td>
            <td>${ord.winning_campaign ? escapeHtml(ord.winning_campaign) : '<span class="text-muted">None</span>'}</td>
            <td>${escapeHtml(ord.discount_applied)}%</td>
            <td><small>${escapeHtml(ord.decision_reason)}</small></td>
        </tr>
    `).join('');
}

function renderAudit(auditEntries) {
    auditTableBody.innerHTML = auditEntries.map(entry => `
        <tr>
            <td>${escapeHtml(entry.id)}</td>
            <td>${escapeHtml(entry.order_id)}</td>
            <td>${escapeHtml(entry.customer_name || 'N/A')}</td>
            <td>${entry.campaign_name ? escapeHtml(entry.campaign_name) : '<span class="text-muted">None</span>'}</td>
            <td>${escapeHtml(entry.discount_applied)}%</td>
            <td>${escapeHtml(entry.allocation_reason)}</td>
            <td>${escapeHtml(entry.evaluation_timestamp)}</td>
        </tr>
    `).join('');
}

function renderSummary(summary) {
    totalAuditCount.textContent = summary.total_allocations;
    activeCampaignsCount.textContent = summary.active_campaigns;
    maxedCampaignsCount.textContent = summary.maxed_campaigns;
    performanceList.innerHTML = summary.top_campaigns.length > 0
        ? summary.top_campaigns.map(item => `
            <li class="list-group-item d-flex justify-content-between align-items-center">
                ${escapeHtml(item.winning_campaign)}
                <span class="badge bg-primary">${escapeHtml(item.uses)} uses</span>
            </li>
        `).join('')
        : '<li class="list-group-item text-muted">No allocations recorded yet.</li>';
}

function renderEvaluation(result) {
    if (!result) {
        evaluationCard.classList.add('d-none');
        return;
    }
    evaluationCard.classList.remove('d-none');
    selectedCampaignLabel.textContent = result.winning_campaign || 'None';
    discountAppliedLabel.textContent = `${result.final_discount}%`;
    decisionReasonLabel.innerHTML = `<strong>Decision Logic:</strong> ${escapeHtml(result.decision_reason)}`;
    matchingCampaignsList.innerHTML = result.matching_campaigns.length > 0
        ? result.matching_campaigns.map(mc => `
            <li style="margin-bottom: 8px; padding: 8px; background: #f0f4f8; border-radius: 6px;">
                <strong>${escapeHtml(mc.name)}</strong>
                <span style="color: #95a5a6; font-size: 13px;">(Priority: <span style="color: #2c3e50; font-weight: 600;">${escapeHtml(mc.priority)}</span>, Discount: <span style="color: #27ae60; font-weight: 600;">${escapeHtml(mc.discount_value)}%</span>)</span>
            </li>
        `).join('')
        : '<li style="color: #95a5a6;">None</li>';
    rejectedCampaignsList.innerHTML = result.rejected_campaigns.length > 0
        ? result.rejected_campaigns.map(rc => `
            <li style="margin-bottom: 8px; padding: 8px; background: #fdeef1; border-radius: 6px;">
                <strong>${escapeHtml(rc.name)}</strong>
                <span class="text-danger" style="font-size: 13px;"> - ${escapeHtml(rc.reason)}</span>
            </li>
        `).join('')
        : '<li style="color: #95a5a6;">None</li>';
}

async function refreshDashboard() {
    try {
        const response = await postJson({ action: 'refresh_dashboard' });
        if (!response.success) {
            return;
        }
        renderCampaigns(response.campaigns);
        renderOrders(response.orders);
        renderAudit(response.audit);
        renderSummary(response.summary);
    } catch (error) {
        console.error('Dashboard refresh failed', error);
    }
}

orderForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    const payload = {
        action: 'submit_order',
        customer_name: document.getElementById('customer-name').value,
        customer_type: document.getElementById('customer-type').value,
        order_amount: document.getElementById('order-amount').value,
    };
    try {
        const result = await postJson(payload);
        if (result.success) {
            showAlert(result.message || 'Order processed successfully.', 'success');
            renderEvaluation(result.result);
            await refreshDashboard();
        } else {
            showAlert(result.message || 'Unable to process order.', 'danger');
        }
    } catch (error) {
        showAlert('Unable to connect to the live engine.', 'danger');
    }
});

campaignForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    const payload = {
        action: 'create_campaign',
        name: document.getElementById('campaign-name').value,
        customer_type: document.getElementById('campaign-customer-type').value,
        min_order_amount: document.getElementById('campaign-min-order').value,
        priority: document.getElementById('campaign-priority').value,
        discount_value: document.getElementById('campaign-discount').value,
        max_usage: document.getElementById('campaign-max-usage').value,
    };
    try {
        const result = await postJson(payload);
        if (result.success) {
            showAlert(result.message || 'Campaign created successfully.', 'success');
            document.getElementById('campaign-name').value = '';
            document.getElementById('campaign-min-order').value = '';
            document.getElementById('campaign-priority').value = '';
            document.getElementById('campaign-discount').value = '';
            document.getElementById('campaign-max-usage').value = '';
            await refreshDashboard();
        } else {
            showAlert(result.message || 'Unable to create campaign.', 'danger');
        }
    } catch (error) {
        showAlert('Unable to connect to the live engine.', 'danger');
    }
});

document.addEventListener('click', async (event) => {
    const toggleButton = event.target.closest('.toggle-campaign-btn');
    if (!toggleButton) {
        return;
    }
    const campaignId = toggleButton.dataset.campaignId;
    const currentStatus = toggleButton.dataset.currentStatus;
    try {
        const result = await postJson({ action: 'toggle_campaign', campaign_id: campaignId, current_status: currentStatus });
        if (result.success) {
            showAlert(result.message || 'Campaign state updated.', 'success');
            await refreshDashboard();
        } else {
            showAlert(result.message || 'Unable to update campaign state.', 'danger');
        }
    } catch (error) {
        showAlert('Unable to connect to the live engine.', 'danger');
    }
});

refreshDashboard();
setInterval(refreshDashboard, 1000);
</script>
</html>
