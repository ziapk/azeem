<?php

/**
 * Per-shop layout of every printed bill and ledger: which columns / totals /
 * header parts are visible, the title, and free header & footer text.
 * Edited in pages/configration/print.php, read by print/*.php and the ledgers.
 *
 * Only what is switched OFF is stored, so a shop that never opened the page (or a
 * part added here later) prints the standard layout. A missing table or a failed
 * read also falls back to the standard layout: printing must never depend on this.
 */
class PrintSettings extends Connection
{
    private $table = 'print_settings';

    /** Each part is key => label. 'locked' columns are always printed. */
    public static function docs()
    {
        $header = [
            'logo' => 'Logo',
            'shop_name' => 'Shop name',
            'address' => 'Address',
            'phones' => 'Phone numbers',
            'title' => 'Bill title',
            'ref' => 'Bill reference no.',
            'party' => 'Customer / supplier name',
            'date' => 'Date & time',
        ];
        $smallHeader = $header;
        unset($smallHeader['title']);
        $footer = ['credit' => 'Software credit line'];

        $large = [
            'col_sr' => 'Sr.#',
            'col_code' => 'Code',
            'col_item' => 'Item',
            'col_qty' => 'Qty',
            'col_price' => 'U. Price',
            'col_dpercent' => 'D. %',
            'col_dprice' => 'D. Price',
            'col_total' => 'Total',
        ];
        $small = [
            'col_item' => 'Item',
            'col_price' => 'Price',
            'col_dprice' => 'D.Price',
            'col_qty' => 'Qty',
            'col_total' => 'Total',
            'col_dtotal' => 'D.Total',
        ];
        $extras = ['bundles' => 'Bundles (inside item)', 'item_note' => 'Item description line'];
        $largeTotals = [
            'tot_qty' => 'Total quantity',
            'tot_invoice' => 'Invoice total',
            'tot_add_discount' => 'Additional discount',
            'tot_discount' => 'Total discount',
            'tot_net' => 'Net invoice',
            'tot_words' => 'Net in words',
            'tot_paid' => 'Amount paid',
            'tot_balance' => 'Bill balance',
            'tot_current' => 'Current account balance',
        ];
        $voucher = [
            'header' => $header,
            'columns' => ['col_sr' => 'Sr.#', 'col_item' => 'Description', 'col_mode' => 'Mode', 'col_total' => 'Amount'],
            'totals' => ['tot_words' => 'Net in words', 'tot_current' => 'Current account balance', 'signs' => 'Signatures'],
            'footer' => $footer,
            'locked' => ['col_item'],
        ];

        $purchaseColumns = [];
        foreach ($large as $key => $label) {
            $purchaseColumns[$key] = $label;
            if ($key == 'col_price') {
                $purchaseColumns['col_utotal'] = 'U. Total';
            }
        }
        $purchaseTotals = $largeTotals;
        $purchaseTotals['tot_net'] = 'Amount after discount';
        $purchaseTotals['tot_exchanged'] = 'Amount exchanged';

        return [
            'sale_large' => [
                'title' => 'Sale Bill (Large)', 'group' => 'Bills', 'header' => $header, 'columns' => $large,
                'totals' => $extras + $largeTotals + ['terms' => 'Terms / note (from Store settings)'],
                'footer' => $footer, 'locked' => ['col_item'],
            ],
            'sale_small' => [
                'title' => 'Sale Bill (Small)', 'group' => 'Bills', 'header' => $smallHeader, 'columns' => $small,
                'totals' => [
                    'tot_invoice' => 'Gross total', 'tot_discount' => 'Discount', 'tot_paid' => 'Deposit',
                    'tot_balance' => 'Bill balance', 'terms' => 'Terms / note (from Store settings)',
                ],
                'footer' => $footer, 'locked' => ['col_item'],
            ],
            'return_large' => [
                'title' => 'Return Bill (Large)', 'group' => 'Bills', 'header' => $header, 'columns' => $large,
                // return_orders stores no payment, so there is no paid / balance line to switch
                'totals' => $extras + array_diff_key($largeTotals, ['tot_paid' => 1, 'tot_balance' => 1]),
                'footer' => $footer, 'locked' => ['col_item'],
            ],
            'return_small' => [
                'title' => 'Return Bill (Small)', 'group' => 'Bills', 'header' => $smallHeader, 'columns' => $small,
                'totals' => [
                    'tot_invoice' => 'Gross total', 'tot_discount' => 'Discount', 'tot_net' => 'Net total',
                ],
                'footer' => $footer, 'locked' => ['col_item'],
            ],
            'purchase' => [
                'title' => 'Purchase Bill', 'group' => 'Bills', 'header' => $header, 'columns' => $purchaseColumns,
                'totals' => $extras + $purchaseTotals, 'footer' => $footer, 'locked' => ['col_item'],
            ],
            'receiving' => ['title' => 'Receiving / Payment', 'group' => 'Bills'] + $voucher,
            'deposit' => ['title' => 'Locker Entry', 'group' => 'Bills'] + $voucher,
            'ledger_party' => [
                'title' => 'Account Ledger (Screen, PDF, Email)', 'group' => 'Ledgers',
                'header' => [
                    'logo' => 'Logo', 'shop_name' => 'Shop name', 'address' => 'Address',
                    'phones' => 'Phone numbers', 'title' => 'Title', 'party' => 'Account name & address',
                ],
                'columns' => [
                    'col_tid' => 'T.ID', 'col_date' => 'Date', 'col_order' => 'Order ID', 'col_ref' => 'Ref.#',
                    'col_item' => 'Description', 'col_type' => 'Entry Type', 'col_debit' => 'Debit',
                    'col_credit' => 'Credit', 'col_balance' => 'Running Balance',
                ],
                'totals' => [
                    'tot_opening' => 'Opening balance', 'tot_amount' => 'Total amount',
                    'tot_paid' => 'Total paid', 'tot_closing' => 'Closing balance',
                ],
                'footer' => ['print_date' => 'Print date (PDF)'],
                'locked' => ['col_item'],
            ],
            'ledger_report' => [
                'title' => 'Ledger Report (Reports page)', 'group' => 'Ledgers',
                'header' => ['shop_name' => 'Shop name', 'title' => 'Title', 'month' => 'Month headings'],
                'columns' => [
                    'col_sr' => 'Sr.#', 'col_date' => 'Date', 'col_item' => 'Narration',
                    'col_debit' => 'Debit', 'col_credit' => 'Credit', 'col_balance' => 'Balance',
                ],
                'totals' => [
                    'tot_opening' => 'Opening balance', 'tot_closing' => 'Closing balance',
                    'tot_debit' => 'Total debit', 'tot_credit' => 'Total credit', 'tot_month' => 'Monthly totals row',
                ],
                'footer' => ['print_date' => 'Print date'],
                'locked' => ['col_item'],
            ],
        ];
    }

    /** Every switch of a document that may be turned off. */
    public static function switches($doc)
    {
        $keys = array_keys($doc['header'] + $doc['columns'] + $doc['totals'] + $doc['footer']);
        return array_values(array_diff($keys, $doc['locked']));
    }

    /** Saved settings of a shop: doc_key => settings array. */
    public function getAll($shopId)
    {
        $dbh = $this->connectionPool->getConnection();
        $result = [];
        try {
            $prepare = $dbh->prepare("SELECT doc_key, settings FROM `{$this->table}` WHERE shop_id=:shop_id");
            $prepare->execute([':shop_id' => (int) $shopId]);
            foreach ($prepare->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $settings = json_decode($row['settings'], true);
                if (is_array($settings)) {
                    $result[$row['doc_key']] = $settings;
                }
            }
        } catch (PDOException $e) {
            // Table not created yet (it is made on the first save): standard layout.
        }
        return $result;
    }

    /** The layout one document prints with. */
    public static function load($docKey, $shopId)
    {
        $draft = self::draft();
        if ($draft !== null) {
            return new PrintLayout($docKey, $draft);
        }
        $self = new PrintSettings();
        $all = $self->getAll($shopId);
        return new PrintLayout($docKey, isset($all[$docKey]) ? $all[$docKey] : []);
    }

    /** Unsaved settings sent by the settings page for its live preview, else null. */
    private static function draft()
    {
        global $userData;
        if (empty($_POST['preview_layout']) || !is_string($_POST['preview_layout']) || empty($userData['role']) || $userData['role'] !== 'owner') {
            return null;
        }
        $posted = json_decode($_POST['preview_layout'], true);
        if (!is_array($posted)) {
            return null;
        }
        $draft = ['hide' => isset($posted['hide']) && is_array($posted['hide']) ? array_filter($posted['hide'], 'is_string') : []];
        foreach (['title', 'header_text', 'footer_text'] as $key) {
            $draft[$key] = isset($posted[$key]) && is_string($posted[$key]) ? trim($posted[$key]) : '';
        }
        return $draft;
    }

    /** Throws PDOException when the settings could not be stored. */
    public function save($shopId, $docKey, $settings)
    {
        $dbh = $this->connectionPool->getConnection();
        $dbh->exec("CREATE TABLE IF NOT EXISTS `{$this->table}` (
            `shop_id` INT NOT NULL,
            `doc_key` VARCHAR(30) NOT NULL,
            `settings` TEXT NOT NULL,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`shop_id`, `doc_key`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $prepare = $dbh->prepare("REPLACE INTO `{$this->table}` (shop_id, doc_key, settings) VALUES (:shop_id, :doc_key, :settings)");
        $prepare->execute([
            ':shop_id' => (int) $shopId,
            ':doc_key' => $docKey,
            ':settings' => json_encode($settings),
        ]);
    }

    /** Newest document of a type in this shop, for the preview. 0 when there is none. */
    public function latestId($docKey, $shopId)
    {
        $queries = [
            'sale' => "SELECT MAX(id) FROM orders WHERE shopId=:shop_id",
            'return' => "SELECT MAX(id) FROM return_orders WHERE shopId=:shop_id",
            'purchase' => "SELECT MAX(id) FROM supply WHERE shopId=:shop_id",
            'receiving' => "SELECT MAX(id) FROM account_transactions WHERE shopId=:shop_id AND flag=1 AND transsaction_type IN ('DIRECT_RECEIVING', 'DIRECT_PAYMENT')",
            'deposit' => "SELECT MAX(id) FROM account_transactions WHERE shopId=:shop_id AND flag=1 AND transsaction_type IN ('CASH_DEPOSIT', 'CASH_WITHDRAWAL')",
        ];
        $type = current(explode('_', $docKey));
        if (!isset($queries[$type])) {
            return 0;
        }
        try {
            $prepare = $this->connectionPool->getConnection()->prepare($queries[$type]);
            $prepare->execute([':shop_id' => (int) $shopId]);
            return (int) $prepare->fetchColumn();
        } catch (PDOException $e) {
            return 0;
        }
    }

    /**
     * A customer / supplier account of this shop to preview the ledgers with:
     * ['type' => 'c'|'s', 'account_id' => id], or null when no account has entries.
     * Prefers a named party with a readable number of entries, most recent first.
     */
    public function sampleLedger($shopId)
    {
        $stmt = "SELECT p.type, p.account_id FROM (
                SELECT 'c' AS type, account_id, is_default FROM customers WHERE shopId=:shop_c AND account_id > 0
                UNION ALL
                SELECT 's' AS type, account_id, 0 AS is_default FROM suppliers WHERE shopId=:shop_s AND account_id > 0
            ) AS p
            JOIN (
                SELECT account_id, COUNT(*) AS entries, MAX(transaction_id) AS last_id
                FROM account_ledger_entries GROUP BY account_id
            ) AS e ON e.account_id = p.account_id
            JOIN account_transactions AS t ON t.id = e.last_id AND t.flag=1 AND t.shopId=:shop_t
            ORDER BY p.is_default = 1, e.entries BETWEEN 5 AND 50 DESC, e.last_id DESC
            LIMIT 1";
        try {
            $prepare = $this->connectionPool->getConnection()->prepare($stmt);
            $prepare->execute([':shop_c' => (int) $shopId, ':shop_s' => (int) $shopId, ':shop_t' => (int) $shopId]);
            $row = $prepare->fetch(PDO::FETCH_ASSOC);
            return $row ? $row : null;
        } catch (PDOException $e) {
            return null;
        }
    }

    /** The ledger PDF's header, body and footer as a plain page, for the preview. */
    public static function previewPage($header, $html, $footer)
    {
        return '<!DOCTYPE html><meta charset="utf-8"><body style="padding: 10px; font-family: Arial, sans-serif; background: #fff; zoom: 0.65">'
            . $header . $html . '<style>th { text-align: center }</style>'
            . '<div style="border-top: 1px solid #ccc; margin-top: 20px; font-size: 11px; text-align: right">' . $footer . '</div></body>';
    }
}

/** What the print templates ask: is this part on, what is the title, the texts. */
class PrintLayout
{
    private $hide = [];
    private $settings;
    private $columns;

    public function __construct($docKey, $settings)
    {
        $docs = PrintSettings::docs();
        $doc = $docs[$docKey];
        $this->settings = $settings;
        $this->columns = array_keys($doc['columns']);
        if (!empty($settings['hide']) && is_array($settings['hide'])) {
            $this->hide = array_diff($settings['hide'], $doc['locked']);
        }
    }

    public function show($key)
    {
        return !in_array($key, $this->hide);
    }

    /**
     * How many columns are hidden, optionally only those after $afterKey.
     * The Item column widens by this much, so the grid under the totals rows
     * keeps its full column count and their colspans hold for any selection.
     */
    public function hiddenColumns($afterKey = null)
    {
        $columns = $this->columns;
        if ($afterKey !== null) {
            $columns = array_slice($columns, array_search($afterKey, $columns) + 1);
        }
        return count(array_intersect($columns, $this->hide));
    }

    public function visibleColumns($keys = null)
    {
        return count(array_diff($keys === null ? $this->columns : $keys, $this->hide));
    }

    /** colspan attribute of the Item column (nothing when no column is hidden). */
    public function itemSpan()
    {
        $hidden = $this->hiddenColumns();
        return $hidden ? ' colspan="' . ($hidden + 1) . '"' : '';
    }

    /** The shop's own title, or $default. */
    public function title($default)
    {
        return empty($this->settings['title']) ? $default : $this->escape($this->settings['title']);
    }

    /** header_text / footer_text as a block of HTML, '' when not set. */
    public function text($key, $style = 'text-align: center; padding: 4px 0;')
    {
        if (empty($this->settings[$key])) {
            return '';
        }
        return '<div dir="auto" style="font-size: 12px; font-weight: normal; ' . $style . '">' . nl2br($this->escape($this->settings[$key])) . '</div>';
    }

    public function textLines($key)
    {
        return empty($this->settings[$key]) ? 0 : substr_count($this->settings[$key], "\n") + 1;
    }

    /**
     * One block of totals: a left cell beside label / value rows. $rows holds
     * [label, value, cellTag]; the left cell spans however many are left on.
     */
    public function totals($left, $leftSpan, $rows, $grid, $leftAttr = 'style="border: 0"', $leftTag = 'td')
    {
        if (!$rows && $left === '') {
            return '';
        }
        $labelSpan = $grid - $leftSpan - 1;
        $html = '';
        foreach ($rows ? array_values($rows) : [null] as $i => $row) {
            $html .= '<tr class="no-border">';
            if ($i == 0) {
                $html .= "<$leftTag colspan=\"$leftSpan\" rowspan=\"" . max(1, count($rows)) . "\" $leftAttr>$left</$leftTag>";
            }
            if ($row) {
                $tag = isset($row[2]) ? $row[2] : 'td';
                $html .= "<$tag class=\"text-right ref\" style=\"border: 0\" colspan=\"$labelSpan\">{$row[0]}</$tag>";
                $html .= "<th class=\"text-right ref\">{$row[1]}</th>";
            } else {
                $html .= '<td style="border: 0" colspan="' . ($labelSpan + 1) . '"></td>';
            }
            $html .= '</tr>';
        }
        return $html;
    }

    /** "Total Quantity … Invoice Total" row; the quantity stays under its column. */
    public function quantityRow($qty, $total, $grid)
    {
        $showQty = $this->show('tot_qty');
        $showTotal = $this->show('tot_invoice');
        if (!$showQty && !$showTotal) {
            return '';
        }
        $lead = 3 + min($this->hiddenColumns('col_qty'), $grid - 6);
        $html = '<tr class="no-border">';
        $html .= '<td valign="top" style="border: 0" class="text-right" colspan="' . $lead . '">' . ($showQty ? 'Total Quantity' : '') . '</td>';
        $html .= '<td valign="top" style="border: 0" class="text-right"><strong>' . ($showQty ? $qty : '') . '</strong></td>';
        $html .= '<td class="text-right ref" style="border: 0" colspan="' . ($grid - $lead - 2) . '">' . ($showTotal ? 'Invoice Total' : '') . '</td>';
        $html .= $showTotal ? '<th class="text-right ref">' . $total . '</th>' : '<td style="border: 0"></td>';
        return $html . '</tr>';
    }

    private function escape($text)
    {
        // mPDF splits header strings on "|", so it must not appear raw.
        return str_replace('|', '&#124;', htmlspecialchars($text, ENT_QUOTES, 'UTF-8'));
    }
}
