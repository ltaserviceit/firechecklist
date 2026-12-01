<?php
session_start();

// 1. Security Check: Kick them out if they aren't the admin
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: index.php");
    exit();
}

// 2. Connect to the Database
require 'db.php';

// 3. Determine Status Filter ('all', 'Pending', or 'Completed')
$raw_status = isset($_GET['status']) ? trim($_GET['status']) : 'all';
if (in_array($raw_status, ['Pending', 'Completed'], true)) {
    $filter_status = $raw_status;
} else {
    $filter_status = 'all';
}

// Optional additional filters
$filter_company = isset($_GET['company']) ? trim($_GET['company']) : '';
$filter_month   = isset($_GET['month']) ? trim($_GET['month']) : '';
$filter_year    = isset($_GET['year']) ? trim($_GET['year']) : '';

// Distinct companies & years for filter controls
$companies_result = $conn->query("SELECT DISTINCT company_name FROM tasks WHERE company_name IS NOT NULL AND company_name != '' ORDER BY company_name ASC");
$years_result = $conn->query("SELECT DISTINCT YEAR(created_at) as yr FROM tasks WHERE created_at IS NOT NULL ORDER BY yr DESC");

$month_names = [
    '01' => 'January', '02' => 'February', '03' => 'March',     '04' => 'April',
    '05' => 'May',      '06' => 'June',     '07' => 'July',      '08' => 'August',
    '09' => 'September','10' => 'October',  '11' => 'November',  '12' => 'December',
];

$where  = [];
$params = [];
$types  = '';

if ($filter_status !== 'all') {
    $where[]  = "status = ?";
    $params[] = $filter_status;
    $types   .= 's';
}
if ($filter_company !== '') {
    $where[]  = "company_name LIKE ?";
    $params[] = '%' . addcslashes($filter_company, '%_') . '%';
    $types   .= 's';
}
if ($filter_month !== '' && $filter_year !== '') {
    $where[]  = "DATE_FORMAT(created_at, '%Y-%m') = ?";
    $params[] = $filter_year . '-' . $filter_month;
    $types   .= 's';
} elseif ($filter_year !== '') {
    $where[]  = "YEAR(created_at) = ?";
    $params[] = $filter_year;
    $types   .= 's';
} elseif ($filter_month !== '') {
    $where[]  = "MONTH(created_at) = ?";
    $params[] = $filter_month;
    $types   .= 's';
}

$sql = "SELECT * FROM tasks";
if (!empty($where)) {
    $sql .= " WHERE " . implode(" AND ", $where);
}
$sql .= " ORDER BY created_at DESC, task_id DESC";

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$tasks_result = $stmt->get_result();

$page_heading = match ($filter_status) {
    'Pending'   => 'Pending Tasks',
    'Completed' => 'Completed Tasks',
    default     => 'All Tasks',
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0">
    <title><?php echo htmlspecialchars($page_heading); ?> - FireSafe Systems</title>
    <style>
        :root {
            --primary: #C41E3A;
            --primary-hover: #a8182f;
            --bg-color: #f4f7f6;
            --surface: #ffffff;
            --text-main: #1a1a1a;
            --text-muted: #6b7280;
            --border: #e5e7eb;
        }

        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #f0f2f5 0%, #e1e4e8 100%);
            color: var(--text-main);
            display: flex;
            min-height: 100vh;
        }

        /* ============ SIDEBAR ============ */
        .sidebar {
            width: 260px;
            background-color: var(--surface);
            border-right: 1.5px solid var(--border);
            display: flex;
            flex-direction: column;
            position: fixed;
            height: 100vh;
            z-index: 100;
        }

        .brand {
            padding: 30px 24px;
            display: flex;
            align-items: center;
            gap: 12px;
            border-bottom: 1px solid var(--border);
        }

        .brand-icon {
            width: 36px;
            height: 36px;
            border-radius: 8px;
            background: var(--primary);
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            box-shadow: 0 4px 10px rgba(196, 30, 58, 0.3);
        }

        .brand-icon svg { width: 18px; height: 18px; stroke: #fff; }

        .brand-name {
            font-size: 15px;
            font-weight: 700;
            color: var(--text-main);
            line-height: 1.2;
        }

        .brand-name span {
            display: block;
            font-size: 11px;
            font-weight: 400;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .nav-links {
            padding: 24px 12px;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .sidebar a {
            display: flex;
            align-items: center;
            gap: 10px;
            color: var(--text-main);
            padding: 12px 16px;
            text-decoration: none;
            font-weight: 500;
            font-size: 14px;
            border-radius: 8px;
            transition: background 0.2s, color 0.2s;
        }

        .sidebar a:hover { background-color: var(--bg-color); }
        .sidebar a.active {
            background-color: rgba(196, 30, 58, 0.08);
            color: var(--primary);
            font-weight: 600;
            border-right: 4px solid var(--primary);
        }

        .logout {
            margin-top: auto;
            margin-bottom: 24px;
            margin-left: 12px;
            margin-right: 12px;
            color: #dc2626 !important;
            background: #fef2f2;
            border: 1px solid #fecaca;
        }
        .logout:hover { background-color: #fca5a5 !important; color: white !important; }

        /* ============ MAIN CONTENT ============ */
        .main-content {
            margin-left: 260px;
            padding: clamp(24px, 5vw, 40px);
            width: calc(100% - 260px);
        }

        .header-section {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            margin-bottom: 24px;
        }

        h1 {
            font-size: clamp(24px, 4vw, 28px);
            font-weight: 700;
            letter-spacing: -0.3px;
            margin-bottom: 4px;
        }

        .subtitle {
            color: var(--text-muted);
            font-size: 14px;
        }

        .back-btn {
            padding: 10px 16px;
            border-radius: 8px;
            border: 1.5px solid var(--border);
            background: var(--surface);
            color: var(--text-main);
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
            transition: all 0.2s ease;
        }

        .back-btn:hover {
            background: var(--bg-color);
            border-color: #c9ccd1;
        }

        /* ============ STATUS TABS ============ */
        .status-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 20px;
        }

        .status-tab {
            padding: 9px 16px;
            border-radius: 8px;
            text-decoration: none;
            font-size: 13px;
            font-weight: 700;
            border: 1.5px solid var(--border);
            background: var(--surface);
            color: var(--text-muted);
            transition: all 0.2s ease;
        }

        .status-tab:hover {
            color: var(--text-main);
            border-color: #c9ccd1;
        }

        .status-tab.active-all {
            background: #eff6ff;
            color: #2563eb;
            border-color: #93c5fd;
        }

        .status-tab.active-pending {
            background: #fef2f2;
            color: #dc2626;
            border-color: #fca5a5;
        }

        .status-tab.active-completed {
            background: #ecfdf5;
            color: #059669;
            border-color: #6ee7b7;
        }

        /* ============ PANEL & FILTERS ============ */
        .panel {
            background: var(--surface);
            border-radius: 12px;
            border: 1.5px solid var(--border);
            border-top: 5px solid var(--primary);
            box-shadow: 0 4px 15px rgba(0,0,0,0.03);
            overflow: hidden;
        }

        .filter-bar {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            gap: 14px;
            padding: 20px 24px;
        }

        .filter-group {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .filter-group label {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--text-muted);
        }

        .filter-group select,
        .filter-group input[type="text"] {
            padding: 10px 14px;
            min-width: 210px;
            border-radius: 8px;
            border: 1.5px solid var(--border);
            background: var(--bg-color);
            color: var(--text-main);
            font-family: inherit;
            font-size: 14px;
        }

        .filter-btn {
            padding: 10.5px 22px;
            border-radius: 8px;
            border: none;
            background: var(--primary);
            color: #fff;
            font-weight: 600;
            font-size: 14px;
            cursor: pointer;
        }

        .filter-btn:hover { background: var(--primary-hover); }

        .filter-clear {
            padding: 10px 16px;
            border-radius: 8px;
            border: 1.5px solid var(--border);
            font-size: 13px;
            font-weight: 600;
            color: var(--text-muted);
            text-decoration: none;
        }

        .filter-clear:hover {
            background: var(--bg-color);
            color: var(--text-main);
        }

        .result-count {
            padding: 0 24px 16px;
            font-size: 13px;
            color: var(--text-muted);
        }

        /* ============ TABLE ============ */
        .table-responsive { overflow-x: auto; width: 100%; }
        table { width: 100%; border-collapse: collapse; min-width: 600px; }

        th {
            background-color: var(--primary);
            color: white;
            text-align: left;
            font-size: 13px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 14px 16px;
        }

        td {
            border-bottom: 1px solid var(--border);
            padding: 16px;
            font-size: 14px;
            color: var(--text-main);
        }

        tr:hover td { background-color: #f9fafb; }
        tr:last-child td { border-bottom: none; }

        .badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            display: inline-block;
        }
        .badge-pending { background-color: #fee2e2; color: #dc2626; border: 1px solid #fecaca; }
        .badge-completed { background-color: #d1fae5; color: #059669; border: 1px solid #a7f3d0; }

        .action-buttons { display: flex; gap: 8px; flex-wrap: wrap; }

        .btn-action {
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            border: 1px solid transparent;
        }

        .btn-view { background: #eff6ff; color: #2563eb; border-color: #bfdbfe; }
        .btn-view:hover { background: #dbeafe; }

        .btn-edit { background: #fef3c7; color: #d97706; border-color: #fde68a; }
        .btn-edit:hover { background: #fde68a; }

        .btn-delete { background: #fef2f2; color: #dc2626; border-color: #fecaca; }
        .btn-delete:hover { background: #fecaca; }

        @media (max-width: 860px) {
            body { flex-direction: column; }
            .sidebar {
                position: relative;
                width: 100%;
                height: auto;
                border-right: none;
                border-bottom: 1.5px solid var(--border);
            }
            .brand { justify-content: center; border-bottom: none; padding: 20px; }
            .nav-links { flex-direction: row; flex-wrap: wrap; justify-content: center; padding: 0 20px 20px; }
            .logout { margin: 0; }
            .main-content { margin-left: 0; width: 100%; }
            .filter-bar { flex-direction: column; align-items: stretch; }
            .filter-group select, .filter-group input[type="text"] { min-width: 0; width: 100%; }
        }
    </style>
</head>
<body>

    <div class="sidebar">
        <div class="brand">
            <div class="brand-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M8.5 14.5A2.5 2.5 0 0 0 11 12c0-1.38-.5-2-1-3-1.072-2.143-.224-4.054 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 1 1-14 0c0-1.153.433-2.294 1-3a2.5 2.5 0 0 0 2.5 2.5z"/>
                </svg>
            </div>
            <div class="brand-name">
                FireSafe Admin
                <span>Dashboard</span>
            </div>
        </div>

        <div class="nav-links">
            <a href="admin_dashboard.php">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect></svg>
                Overview
            </a>
            <a href="admin_create.php">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                Create Task
            </a>
            <a href="logout.php" class="logout" onclick="return confirm('Are you sure you want to logout?');">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
                Sign Out
            </a>
        </div>
    </div>

    <div class="main-content">
        <div class="header-section">
            <div>
                <h1><?php echo htmlspecialchars($page_heading); ?></h1>
                <p class="subtitle">Viewing maintenance checklist records by status.</p>
            </div>
            <a href="admin_dashboard.php" class="back-btn">&larr; Back to Overview</a>
        </div>

        <div class="status-tabs">
            <a href="admin_tasks.php?status=all" class="status-tab <?php echo $filter_status === 'all' ? 'active-all' : ''; ?>">All Tasks</a>
            <a href="admin_tasks.php?status=Pending" class="status-tab <?php echo $filter_status === 'Pending' ? 'active-pending' : ''; ?>">Pending Tasks</a>
            <a href="admin_tasks.php?status=Completed" class="status-tab <?php echo $filter_status === 'Completed' ? 'active-completed' : ''; ?>">Completed Tasks</a>
        </div>

        <div class="panel">
            <form method="GET" class="filter-bar">
                <input type="hidden" name="status" value="<?php echo htmlspecialchars($filter_status, ENT_QUOTES, 'UTF-8'); ?>">

                <div class="filter-group">
                    <label for="filter-company">Company</label>
                    <input type="text" id="filter-company" name="company" list="company-list" placeholder="Type company name..." value="<?php echo htmlspecialchars($filter_company); ?>" autocomplete="off">
                    <datalist id="company-list">
                        <?php while ($c = $companies_result->fetch_assoc()): ?>
                            <option value="<?php echo htmlspecialchars($c['company_name']); ?>">
                        <?php endwhile; ?>
                    </datalist>
                </div>

                <div class="filter-group">
                    <label for="filter-month">Month</label>
                    <select id="filter-month" name="month">
                        <option value="">Any Month</option>
                        <?php foreach ($month_names as $num => $name): ?>
                            <option value="<?php echo $num; ?>" <?php echo ($filter_month === $num) ? 'selected' : ''; ?>><?php echo $name; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-group">
                    <label for="filter-year">Year</label>
                    <select id="filter-year" name="year">
                        <option value="">Any Year</option>
                        <?php while ($y = $years_result->fetch_assoc()): ?>
                            <option value="<?php echo $y['yr']; ?>" <?php echo ($filter_year === (string)$y['yr']) ? 'selected' : ''; ?>><?php echo $y['yr']; ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <button type="submit" class="filter-btn">Apply Filter</button>
                <?php if ($filter_company !== '' || $filter_month !== '' || $filter_year !== ''): ?>
                    <a href="admin_tasks.php?status=<?php echo urlencode($filter_status); ?>" class="filter-clear">Clear Filters</a>
                <?php endif; ?>
            </form>

            <div class="result-count">
                Showing <strong><?php echo $tasks_result->num_rows; ?></strong> <?php echo $tasks_result->num_rows === 1 ? 'task' : 'tasks'; ?>.
            </div>

            <div class="table-responsive">
                <table>
                    <tr>
                        <th>ID</th>
                        <th>Company Name</th>
                        <th>Building Name</th>
                        <th>Date Created</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                    <?php if ($tasks_result->num_rows > 0): ?>
                        <?php $display_id = 1; ?>
                        <?php while ($row = $tasks_result->fetch_assoc()): ?>
                            <tr>
                                <td style="font-weight: 600;">#<?php echo str_pad($display_id++, 2, '0', STR_PAD_LEFT); ?></td>
                                <td style="font-weight: 500; color: #111;"><?php echo htmlspecialchars($row['company_name']); ?></td>
                                <td><?php echo htmlspecialchars($row['building_name']); ?></td>
                                <td style="color: var(--text-muted); font-size: 13px;"><?php echo date('d M Y', strtotime($row['created_at'])); ?></td>
                                <td>
                                    <?php if ($row['status'] === 'Pending'): ?>
                                        <span class="badge badge-pending">Pending</span>
                                    <?php else: ?>
                                        <span class="badge badge-completed">Completed</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="action-buttons">
                                        <?php if ($row['status'] === 'Completed'): ?>
                                            <a href="view_report.php?task_id=<?php echo $row['task_id']; ?>" class="btn-action btn-view">View</a>
                                        <?php endif; ?>
                                        <a href="admin_edit.php?task_id=<?php echo $row['task_id']; ?>" class="btn-action btn-edit">Edit</a>
                                        <form action="delete_task.php" method="POST" onsubmit="return confirm('Are you sure you want to delete this task? This cannot be undone.');" style="margin: 0;">
                                            <input type="hidden" name="task_id" value="<?php echo $row['task_id']; ?>">
                                            <button type="submit" class="btn-action btn-delete">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" style="text-align:center; padding: 40px; color: var(--text-muted);">
                                No tasks found for this selection.
                            </td>
                        </tr>
                    <?php endif; ?>
                </table>
            </div>
        </div>
    </div>

</body>
</html>