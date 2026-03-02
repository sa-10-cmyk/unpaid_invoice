<?php

if (!defined("WHMCS")) {
    die("This file cannot be accessed directly");
}

use WHMCS\Database\Capsule;

/**
 * Add a widget to the admin dashboard showing a quick summary
 * of clients with more than 2 unpaid invoices.
 */
add_hook('AdminHomeWidgets', 1, function () {
    return new UnpaidInvoicesWidget();
});

class UnpaidInvoicesWidget extends \WHMCS\Module\AbstractWidget
{
    protected $title = 'Unpaid Invoices Summary';
    protected $description = 'Quick overview of clients with multiple unpaid invoices.';
    protected $columns = 1;
    protected $weight = 60;
    protected $cache = true;
    protected $cacheExpiry = 300; // 5 minutes
    protected $requiredPermission = '';

    public function getData()
    {
        $today = date('Y-m-d 23:59:59');

        $results = Capsule::select(
            "SELECT COUNT(*) as client_count, SUM(sub.total_unpaid) as grand_total
             FROM (
                 SELECT i.userid, SUM(i.total) as total_unpaid
                 FROM tblinvoices i
                 WHERE i.status = 'Unpaid' AND i.duedate <= ?
                 GROUP BY i.userid
                 HAVING COUNT(i.id) > 2
             ) sub",
            [$today]
        );

        // Get default currency (id = 1 is the default in WHMCS)
        $defaultCurrency = Capsule::table('tblcurrencies')
            ->where('default', 1)
            ->first();

        return [
            'client_count'    => $results[0]->client_count ?? 0,
            'grand_total'     => $results[0]->grand_total ?? 0,
            'currency_prefix' => $defaultCurrency->prefix ?? '',
            'currency_suffix' => $defaultCurrency->suffix ?? '',
        ];
    }

    public function generateOutput($data)
    {
        $clientCount    = (int) $data['client_count'];
        $grandTotal     = number_format((float) $data['grand_total'], 2);
        $currencyPrefix = htmlspecialchars($data['currency_prefix']);
        $currencySuffix = htmlspecialchars($data['currency_suffix']);
        $link           = 'addonmodules.php?module=unpaid_invoices';

        $html = '<div class="widget-content-padded">';

        if ($clientCount > 0) {
            $html .= '<div style="text-align: center; padding: 10px;">';
            $html .= '<div style="font-size: 36px; font-weight: bold; color: #d9534f;">' . $clientCount . '</div>';
            $html .= '<div style="font-size: 14px; color: #666;">clients with &gt; 2 unpaid invoices</div>';
            $html .= '<div style="font-size: 20px; font-weight: bold; color: #d9534f; margin-top: 10px;">' . $currencyPrefix . $grandTotal . $currencySuffix . '</div>';
            $html .= '<div style="font-size: 14px; color: #666;">total unpaid amount</div>';
            $html .= '<div style="margin-top: 15px;">';
            $html .= '<a href="' . $link . '" class="btn btn-warning">View Details</a>';
            $html .= '</div>';
            $html .= '</div>';
        } else {
            $html .= '<div style="text-align: center; padding: 20px; color: #5cb85c;">';
            $html .= '<i class="fas fa-check-circle" style="font-size: 32px;"></i>';
            $html .= '<p style="margin-top: 10px;">All clients have 2 or fewer unpaid invoices.</p>';
            $html .= '</div>';
        }

        $html .= '</div>';

        return $html;
    }
}
