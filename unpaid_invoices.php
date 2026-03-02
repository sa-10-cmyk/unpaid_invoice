<?php

if (!defined("WHMCS")) {
    die("This file cannot be accessed directly");
}

use WHMCS\Database\Capsule;

/**
 * Addon module configuration.
 */
function unpaid_invoices_config()
{
    return [
        'name'        => 'Unpaid Invoices List',
        'description' => 'Lists clients who have more than 2 unpaid invoices with filtering by date.',
        'version'     => '1.2.0',
        'author'      => 'WHMCS Admin',
        'language'    => 'english',
        'fields'      => [
            'min_unpaid' => [
                'FriendlyName' => 'Minimum Unpaid Invoices',
                'Type'         => 'text',
                'Size'         => '5',
                'Default'      => '2',
                'Description'  => 'Show clients with more than this number of unpaid invoices.',
            ],
            'per_page' => [
                'FriendlyName' => 'Results Per Page',
                'Type'         => 'text',
                'Size'         => '5',
                'Default'      => '25',
                'Description'  => 'Number of rows to display per page.',
            ],
        ],
    ];
}

/**
 * Addon activation hook.
 */
function unpaid_invoices_activate()
{
    return ['status' => 'success', 'description' => 'Unpaid Invoices addon activated successfully.'];
}

/**
 * Addon deactivation hook.
 */
function unpaid_invoices_deactivate()
{
    return ['status' => 'success', 'description' => 'Unpaid Invoices addon deactivated successfully.'];
}

/**
 * Load all currencies into an id => {prefix, suffix, code} map.
 */
function unpaid_invoices_getCurrencyMap()
{
    static $map = null;
    if ($map !== null) {
        return $map;
    }
    $map = [];
    $currencies = Capsule::table('tblcurrencies')->get();
    foreach ($currencies as $cur) {
        $map[(int) $cur->id] = $cur;
    }
    return $map;
}

/**
 * Format an amount with the correct currency symbol.
 */
function unpaid_invoices_formatCurrency($amount, $currencyId)
{
    $map = unpaid_invoices_getCurrencyMap();
    $cur = $map[(int) $currencyId] ?? null;

    $formatted = number_format((float) $amount, 2);

    if (!$cur) {
        return $formatted;
    }

    $prefix = isset($cur->prefix) ? $cur->prefix : '';
    $suffix = isset($cur->suffix) ? $cur->suffix : '';

    return htmlspecialchars($prefix) . $formatted . htmlspecialchars($suffix);
}

/**
 * Build a sortable column header link.
 */
function unpaid_invoices_sortHeader($label, $column, $currentSort, $currentOrder, $baseUrl, $align = 'left')
{
    $nextOrder = ($currentSort === $column && $currentOrder === 'asc') ? 'desc' : 'asc';
    $arrow = '';
    if ($currentSort === $column) {
        $arrow = ($currentOrder === 'asc') ? ' &#9650;' : ' &#9660;';
    }
    $url = $baseUrl . '&sort=' . urlencode($column) . '&order=' . $nextOrder;
    $style = 'padding: 10px; text-align: ' . $align . '; background: #f5f5f5; border-bottom: 2px solid #ddd; cursor: pointer; white-space: nowrap;';

    return '<th style="' . $style . '"><a href="' . htmlspecialchars($url) . '" style="color: #333; text-decoration: none;">' . $label . $arrow . '</a></th>';
}

/**
 * Admin area output.
 */
function unpaid_invoices_output($vars)
{
    $moduleLink = $vars['modulelink'];
    $minUnpaid  = isset($vars['min_unpaid']) && (int) $vars['min_unpaid'] > 0
        ? (int) $vars['min_unpaid']
        : 2;
    $perPage = isset($vars['per_page']) && (int) $vars['per_page'] > 0
        ? (int) $vars['per_page']
        : 25;

    // Determine the filter date (till date). Default is today.
    $tillDate = date('Y-m-d');
    if (isset($_GET['till_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['till_date'])) {
        $tillDate = $_GET['till_date'];
    }

    // Current page number
    $page = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;

    // Sorting
    $sortBy    = isset($_GET['sort']) ? $_GET['sort'] : '';
    $sortOrder = (isset($_GET['order']) && strtolower($_GET['order']) === 'desc') ? 'desc' : 'asc';

    // Currency filter (0 = all currencies)
    $filterCurrency = isset($_GET['currency']) ? (int) $_GET['currency'] : 0;

    // Check if we are viewing a specific client's invoices.
    $viewClientId = isset($_GET['view_client']) ? (int) $_GET['view_client'] : 0;

    echo '<div style="font-family: Arial, sans-serif;">';

    if ($viewClientId > 0) {
        renderClientInvoices($viewClientId, $tillDate, $moduleLink, $page, $perPage, $sortBy, $sortOrder);
    } else {
        renderClientList($moduleLink, $minUnpaid, $tillDate, $page, $perPage, $sortBy, $sortOrder, $filterCurrency);
    }

    echo '</div>';
}

/**
 * Render the main client list with unpaid invoice summaries.
 */
function renderClientList($moduleLink, $minUnpaid, $tillDate, $page, $perPage, $sortBy, $sortOrder, $filterCurrency = 0)
{
    $tillDateEnd = $tillDate . ' 23:59:59';

    // Allowed sort columns for the client list
    $allowedSorts = [
        'userid'              => 't.userid',
        'client_name'         => 't.client_name',
        'unpaid_count'        => 't.unpaid_count',
        'total_unpaid_amount' => 't.total_unpaid_amount',
        'currency_code'       => 't.currency_code',
    ];
    $sqlSort  = isset($allowedSorts[$sortBy]) ? $allowedSorts[$sortBy] : 't.unpaid_count';
    $sqlOrder = ($sortOrder === 'asc') ? 'ASC' : 'DESC';
    // Default sort for client list: unpaid_count DESC
    if (!isset($allowedSorts[$sortBy])) {
        $sortBy    = 'unpaid_count';
        $sqlOrder  = 'DESC';
        $sortOrder = 'desc';
    }

    // Load currencies for the filter dropdown
    $currencyMap = unpaid_invoices_getCurrencyMap();

    echo '<h2>Clients with More Than ' . (int) $minUnpaid . ' Unpaid Invoices</h2>';

    // Filter form: date + currency
    echo '<form method="GET" action="addonmodules.php" style="margin-bottom: 20px; display: flex; align-items: center; gap: 15px; flex-wrap: wrap;">';
    echo '<input type="hidden" name="module" value="unpaid_invoices">';
    echo '<div>';
    echo '<label for="till_date"><strong>Up to date:</strong></label> ';
    echo '<input type="date" id="till_date" name="till_date" value="' . htmlspecialchars($tillDate) . '" style="padding: 5px; border: 1px solid #ccc; border-radius: 3px;">';
    echo '</div>';
    echo '<div>';
    echo '<label for="currency"><strong>Currency:</strong></label> ';
    echo '<select id="currency" name="currency" style="padding: 5px; border: 1px solid #ccc; border-radius: 3px;">';
    echo '<option value="0">All Currencies</option>';
    foreach ($currencyMap as $cid => $cur) {
        $selected = ($filterCurrency === $cid) ? ' selected' : '';
        $curLabel = htmlspecialchars($cur->code) . ' (' . htmlspecialchars(trim($cur->prefix . ' ' . $cur->suffix)) . ')';
        echo '<option value="' . $cid . '"' . $selected . '>' . $curLabel . '</option>';
    }
    echo '</select>';
    echo '</div>';
    echo '<button type="submit" class="btn btn-primary" style="padding: 5px 15px;">Filter</button>';
    echo '</form>';

    // Build WHERE clause for currency filter
    $currencyWhere = '';
    $queryParams   = [$tillDateEnd, $minUnpaid];
    if ($filterCurrency > 0) {
        $currencyWhere = ' AND c.currency = ?';
        $queryParams[] = $filterCurrency;
    }

    // Get total count of matching clients for pagination.
    $countResult = Capsule::select(
        "SELECT COUNT(*) AS total_clients
         FROM (
             SELECT i.userid
             FROM tblinvoices i
             INNER JOIN tblclients c ON c.id = i.userid
             WHERE i.status = 'Unpaid'
               AND i.duedate <= ?{$currencyWhere}
             GROUP BY i.userid
             HAVING COUNT(i.id) > ?
         ) AS sub",
        $filterCurrency > 0 ? [$tillDateEnd, $filterCurrency, $minUnpaid] : [$tillDateEnd, $minUnpaid]
    );

    $totalClients = (int) ($countResult[0]->total_clients ?? 0);

    if ($totalClients === 0) {
        echo '<div class="alert alert-info" style="padding: 15px; background: #d9edf7; border: 1px solid #bce8f1; border-radius: 4px; color: #31708f;">';
        echo 'No clients found with more than ' . (int) $minUnpaid . ' unpaid invoices as of ' . htmlspecialchars($tillDate) . '.';
        echo '</div>';
        return;
    }

    $totalPages = (int) ceil($totalClients / $perPage);
    $page       = min($page, $totalPages);
    $offset     = ($page - 1) * $perPage;

    // Query paginated results with client currency.
    $mainParams = $filterCurrency > 0
        ? [$tillDateEnd, $filterCurrency, $minUnpaid, $perPage, $offset]
        : [$tillDateEnd, $minUnpaid, $perPage, $offset];

    $results = Capsule::select(
        "SELECT
            t.userid,
            t.client_name,
            t.unpaid_count,
            t.total_unpaid_amount,
            t.currency_id,
            t.currency_code
        FROM (
            SELECT
                i.userid,
                CONCAT(c.firstname, ' ', c.lastname) AS client_name,
                c.currency AS currency_id,
                cur.code AS currency_code,
                COUNT(i.id) AS unpaid_count,
                SUM(i.total) AS total_unpaid_amount
            FROM tblinvoices i
            INNER JOIN tblclients c ON c.id = i.userid
            INNER JOIN tblcurrencies cur ON cur.id = c.currency
            WHERE i.status = 'Unpaid'
              AND i.duedate <= ?{$currencyWhere}
            GROUP BY i.userid, c.firstname, c.lastname, c.currency, cur.code
            HAVING COUNT(i.id) > ?
        ) AS t
        ORDER BY {$sqlSort} {$sqlOrder}
        LIMIT ? OFFSET ?",
        $mainParams
    );

    // Summary bar
    echo '<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; padding: 10px; background: #f5f5f5; border-radius: 4px;">';
    echo '<span>Showing <strong>' . ($offset + 1) . '&ndash;' . min($offset + $perPage, $totalClients) . '</strong> of <strong>' . $totalClients . '</strong> clients</span>';
    echo '</div>';

    // Base URL for sorting (preserves date + currency filter, resets page to 1)
    $sortBaseUrl = $moduleLink . '&till_date=' . urlencode($tillDate) . '&currency=' . (int) $filterCurrency;

    echo '<table class="datatable" width="100%" border="0" cellspacing="1" cellpadding="3">';
    echo '<thead>';
    echo '<tr>';
    echo '<th style="padding: 10px; text-align: left; background: #f5f5f5; border-bottom: 2px solid #ddd;">#</th>';
    echo unpaid_invoices_sortHeader('Client ID', 'userid', $sortBy, $sortOrder, $sortBaseUrl, 'left');
    echo unpaid_invoices_sortHeader('Client Name', 'client_name', $sortBy, $sortOrder, $sortBaseUrl, 'left');
    echo unpaid_invoices_sortHeader('Currency', 'currency_code', $sortBy, $sortOrder, $sortBaseUrl, 'center');
    echo unpaid_invoices_sortHeader('Unpaid Invoices', 'unpaid_count', $sortBy, $sortOrder, $sortBaseUrl, 'center');
    echo unpaid_invoices_sortHeader('Total Unpaid Amount', 'total_unpaid_amount', $sortBy, $sortOrder, $sortBaseUrl, 'right');
    echo '<th style="padding: 10px; text-align: center; background: #f5f5f5; border-bottom: 2px solid #ddd;">Action</th>';
    echo '</tr>';
    echo '</thead>';
    echo '<tbody>';

    $serial = $offset;

    foreach ($results as $row) {
        $serial++;
        $bgColor = ($serial % 2 === 0) ? '#f9f9f9' : '#ffffff';

        $viewUrl = $moduleLink . '&view_client=' . (int) $row->userid
            . '&till_date=' . urlencode($tillDate);

        $clientProfileUrl = 'clientssummary.php?userid=' . (int) $row->userid;

        echo '<tr style="background: ' . $bgColor . ';">';
        echo '<td style="padding: 8px;">' . $serial . '</td>';
        echo '<td style="padding: 8px;">';
        echo '<a href="' . htmlspecialchars($clientProfileUrl) . '">' . (int) $row->userid . '</a>';
        echo '</td>';
        echo '<td style="padding: 8px;">';
        echo '<a href="' . htmlspecialchars($clientProfileUrl) . '">' . htmlspecialchars($row->client_name) . '</a>';
        echo '</td>';
        echo '<td style="padding: 8px; text-align: center;">' . htmlspecialchars($row->currency_code) . '</td>';
        echo '<td style="padding: 8px; text-align: center;">';
        echo '<a href="' . htmlspecialchars($viewUrl) . '" style="color: #d9534f; font-weight: bold; text-decoration: none;">';
        echo (int) $row->unpaid_count;
        echo '</a>';
        echo '</td>';
        echo '<td style="padding: 8px; text-align: right; color: #d9534f; font-weight: bold;">';
        echo unpaid_invoices_formatCurrency($row->total_unpaid_amount, $row->currency_id);
        echo '</td>';
        echo '<td style="padding: 8px; text-align: center;">';
        echo '<a href="' . htmlspecialchars($viewUrl) . '" class="btn btn-warning btn-sm" style="padding: 4px 12px; text-decoration: none;">View Invoices</a>';
        echo '</td>';
        echo '</tr>';
    }

    echo '</tbody>';
    echo '</table>';

    // Pagination controls (preserve sort + currency in pagination links)
    $baseUrl = $moduleLink . '&till_date=' . urlencode($tillDate) . '&currency=' . (int) $filterCurrency . '&sort=' . urlencode($sortBy) . '&order=' . urlencode($sortOrder);
    renderPagination($baseUrl, $page, $totalPages, $totalClients);
}

/**
 * Render a specific client's unpaid invoices.
 */
function renderClientInvoices($clientId, $tillDate, $moduleLink, $page, $perPage, $sortBy, $sortOrder)
{
    $tillDateEnd = $tillDate . ' 23:59:59';

    // Allowed sort columns for the invoice list
    $allowedSorts = [
        'id'       => 'id',
        'date'     => 'date',
        'duedate'  => 'duedate',
        'subtotal' => 'subtotal',
        'credit'   => 'credit',
        'total'    => 'total',
    ];
    $sqlSort  = isset($allowedSorts[$sortBy]) ? $allowedSorts[$sortBy] : 'duedate';
    $sqlOrder = ($sortOrder === 'asc') ? 'ASC' : 'DESC';
    // Default sort for invoices: duedate ASC
    if (!isset($allowedSorts[$sortBy])) {
        $sortBy    = 'duedate';
        $sqlOrder  = 'ASC';
        $sortOrder = 'asc';
    }

    // Get client info with currency
    $client = Capsule::table('tblclients')
        ->where('id', $clientId)
        ->first();

    if (!$client) {
        echo '<div class="alert alert-danger" style="padding: 15px;">Client not found.</div>';
        return;
    }

    $clientName   = htmlspecialchars($client->firstname . ' ' . $client->lastname);
    $clientEmail  = htmlspecialchars($client->email);
    $currencyId   = (int) $client->currency;

    // Back button
    $backUrl = $moduleLink . '&till_date=' . urlencode($tillDate);
    echo '<a href="' . htmlspecialchars($backUrl) . '" class="btn btn-default" style="margin-bottom: 15px; display: inline-block; padding: 6px 15px; text-decoration: none; border: 1px solid #ccc; border-radius: 3px; background: #fff; color: #333;">';
    echo '&larr; Back to Client List</a>';

    echo '<h2>Unpaid Invoices for ' . $clientName . '</h2>';
    echo '<p><strong>Email:</strong> ' . $clientEmail . ' | ';
    echo '<strong>Client ID:</strong> <a href="clientssummary.php?userid=' . (int) $clientId . '">' . (int) $clientId . '</a></p>';

    // Get total count and amount for this client's unpaid invoices.
    $countRow = Capsule::table('tblinvoices')
        ->where('userid', $clientId)
        ->where('status', 'Unpaid')
        ->where('duedate', '<=', $tillDateEnd)
        ->selectRaw('COUNT(*) as total_invoices, SUM(total) as total_amount')
        ->first();

    $totalInvoices = (int) ($countRow->total_invoices ?? 0);
    $totalAmount   = (float) ($countRow->total_amount ?? 0);

    if ($totalInvoices === 0) {
        echo '<div class="alert alert-info" style="padding: 15px; background: #d9edf7; border: 1px solid #bce8f1; border-radius: 4px; color: #31708f;">';
        echo 'No unpaid invoices found for this client up to ' . htmlspecialchars($tillDate) . '.';
        echo '</div>';
        return;
    }

    $totalPages = (int) ceil($totalInvoices / $perPage);
    $page       = min($page, $totalPages);
    $offset     = ($page - 1) * $perPage;

    // Fetch paginated invoices with sorting
    $invoices = Capsule::table('tblinvoices')
        ->where('userid', $clientId)
        ->where('status', 'Unpaid')
        ->where('duedate', '<=', $tillDateEnd)
        ->orderByRaw("{$sqlSort} {$sqlOrder}")
        ->offset($offset)
        ->limit($perPage)
        ->get();

    // Summary bar
    echo '<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; padding: 10px; background: #f5f5f5; border-radius: 4px;">';
    echo '<span>Showing <strong>' . ($offset + 1) . '&ndash;' . min($offset + $perPage, $totalInvoices) . '</strong> of <strong>' . $totalInvoices . '</strong> invoices</span>';
    echo '<span style="color: #d9534f; font-weight: bold;">Total Unpaid: ' . unpaid_invoices_formatCurrency($totalAmount, $currencyId) . '</span>';
    echo '</div>';

    // Base URL for sorting (preserves view_client + date, resets page to 1)
    $sortBaseUrl = $moduleLink . '&view_client=' . (int) $clientId . '&till_date=' . urlencode($tillDate);

    echo '<table class="datatable" width="100%" border="0" cellspacing="1" cellpadding="3">';
    echo '<thead>';
    echo '<tr>';
    echo '<th style="padding: 10px; text-align: left; background: #f5f5f5; border-bottom: 2px solid #ddd;">#</th>';
    echo unpaid_invoices_sortHeader('Invoice ID', 'id', $sortBy, $sortOrder, $sortBaseUrl, 'left');
    echo unpaid_invoices_sortHeader('Invoice Date', 'date', $sortBy, $sortOrder, $sortBaseUrl, 'left');
    echo unpaid_invoices_sortHeader('Due Date', 'duedate', $sortBy, $sortOrder, $sortBaseUrl, 'left');
    echo unpaid_invoices_sortHeader('Subtotal', 'subtotal', $sortBy, $sortOrder, $sortBaseUrl, 'right');
    echo unpaid_invoices_sortHeader('Credit', 'credit', $sortBy, $sortOrder, $sortBaseUrl, 'right');
    echo unpaid_invoices_sortHeader('Total', 'total', $sortBy, $sortOrder, $sortBaseUrl, 'right');
    echo '<th style="padding: 10px; text-align: center; background: #f5f5f5; border-bottom: 2px solid #ddd;">Action</th>';
    echo '</tr>';
    echo '</thead>';
    echo '<tbody>';

    $serial = $offset;

    foreach ($invoices as $invoice) {
        $serial++;
        $bgColor = ($serial % 2 === 0) ? '#f9f9f9' : '#ffffff';

        // Link to the WHMCS admin invoice page
        $invoiceUrl = 'invoices.php?action=edit&id=' . (int) $invoice->id;

        // Determine if overdue
        $isOverdue = strtotime($invoice->duedate) < strtotime(date('Y-m-d'));
        $dueDateStyle = $isOverdue ? 'color: #d9534f; font-weight: bold;' : '';

        echo '<tr style="background: ' . $bgColor . ';">';
        echo '<td style="padding: 8px;">' . $serial . '</td>';
        echo '<td style="padding: 8px;">';
        echo '<a href="' . htmlspecialchars($invoiceUrl) . '" style="font-weight: bold;">#' . (int) $invoice->id . '</a>';
        echo '</td>';
        echo '<td style="padding: 8px;">' . htmlspecialchars($invoice->date) . '</td>';
        echo '<td style="padding: 8px; ' . $dueDateStyle . '">' . htmlspecialchars($invoice->duedate);
        if ($isOverdue) {
            echo ' <span style="font-size: 11px;">(Overdue)</span>';
        }
        echo '</td>';
        echo '<td style="padding: 8px; text-align: right;">' . unpaid_invoices_formatCurrency($invoice->subtotal, $currencyId) . '</td>';
        echo '<td style="padding: 8px; text-align: right;">' . unpaid_invoices_formatCurrency($invoice->credit, $currencyId) . '</td>';
        echo '<td style="padding: 8px; text-align: right; font-weight: bold;">' . unpaid_invoices_formatCurrency($invoice->total, $currencyId) . '</td>';
        echo '<td style="padding: 8px; text-align: center;">';
        echo '<a href="' . htmlspecialchars($invoiceUrl) . '" class="btn btn-info btn-sm" style="padding: 4px 12px; text-decoration: none;">View Invoice</a>';
        echo '</td>';
        echo '</tr>';
    }

    echo '</tbody>';
    echo '</table>';

    // Pagination controls (preserve sort in pagination links)
    $baseUrl = $moduleLink . '&view_client=' . (int) $clientId . '&till_date=' . urlencode($tillDate) . '&sort=' . urlencode($sortBy) . '&order=' . urlencode($sortOrder);
    renderPagination($baseUrl, $page, $totalPages, $totalInvoices);
}

/**
 * Render pagination navigation.
 */
function renderPagination($baseUrl, $currentPage, $totalPages, $totalItems)
{
    if ($totalPages <= 1) {
        return;
    }

    $btnStyle = 'display: inline-block; padding: 6px 12px; margin: 2px; text-decoration: none; border: 1px solid #ddd; border-radius: 3px; color: #337ab7; background: #fff;';
    $activeStyle = 'display: inline-block; padding: 6px 12px; margin: 2px; text-decoration: none; border: 1px solid #337ab7; border-radius: 3px; color: #fff; background: #337ab7; font-weight: bold;';
    $disabledStyle = 'display: inline-block; padding: 6px 12px; margin: 2px; text-decoration: none; border: 1px solid #ddd; border-radius: 3px; color: #ccc; background: #f9f9f9; cursor: not-allowed;';

    echo '<div style="margin-top: 15px; text-align: center;">';

    // Previous button
    if ($currentPage > 1) {
        echo '<a href="' . htmlspecialchars($baseUrl . '&page=' . ($currentPage - 1)) . '" style="' . $btnStyle . '">&laquo; Previous</a>';
    } else {
        echo '<span style="' . $disabledStyle . '">&laquo; Previous</span>';
    }

    // Page number buttons — show a window around the current page.
    $windowSize = 2;
    $startPage = max(1, $currentPage - $windowSize);
    $endPage   = min($totalPages, $currentPage + $windowSize);

    // Always show first page
    if ($startPage > 1) {
        echo '<a href="' . htmlspecialchars($baseUrl . '&page=1') . '" style="' . $btnStyle . '">1</a>';
        if ($startPage > 2) {
            echo '<span style="display: inline-block; padding: 6px 8px; color: #999;">&hellip;</span>';
        }
    }

    for ($p = $startPage; $p <= $endPage; $p++) {
        if ($p === $currentPage) {
            echo '<span style="' . $activeStyle . '">' . $p . '</span>';
        } else {
            echo '<a href="' . htmlspecialchars($baseUrl . '&page=' . $p) . '" style="' . $btnStyle . '">' . $p . '</a>';
        }
    }

    // Always show last page
    if ($endPage < $totalPages) {
        if ($endPage < $totalPages - 1) {
            echo '<span style="display: inline-block; padding: 6px 8px; color: #999;">&hellip;</span>';
        }
        echo '<a href="' . htmlspecialchars($baseUrl . '&page=' . $totalPages) . '" style="' . $btnStyle . '">' . $totalPages . '</a>';
    }

    // Next button
    if ($currentPage < $totalPages) {
        echo '<a href="' . htmlspecialchars($baseUrl . '&page=' . ($currentPage + 1)) . '" style="' . $btnStyle . '">Next &raquo;</a>';
    } else {
        echo '<span style="' . $disabledStyle . '">Next &raquo;</span>';
    }

    echo '</div>';

    // Page info text
    echo '<div style="text-align: center; margin-top: 8px; color: #666; font-size: 13px;">';
    echo 'Page ' . $currentPage . ' of ' . $totalPages . ' (' . $totalItems . ' total)';
    echo '</div>';
}
