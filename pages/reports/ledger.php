<?php
include_once dirname(__FILE__) . '/../../include/settings.php';
include_once dirname(__FILE__) . '/../../../portal/mpdf/mpdf.php';
$doubleEntry = new DoubleEntry();
$layout = PrintSettings::load('ledger_report', $shop['id']);

// Settings page preview: same content as the PDF, first entries only.
$preview = !empty($_GET['preview']);
if ($preview) {
    $_POST = ['account_id' => (int) $_GET['account_id'], 'type' => $_GET['type'] == 's' ? 's' : 'c'];
}

$params = array();
$from = $_POST['from'];
$to = $_POST['to'];
$account_id = $_POST['account_id'];
$_POST['user'] = $_SESSION['user'];
$entries = $doubleEntry->getLedgerByAccount($_POST);
if ($preview) {
    $entries['rows'] = array_slice($entries['rows'], 0, 50);
}

$totals = ['credit' => 0, 'debit' => 0];
foreach ($entries['rows'] as $key => $value) {
    // Changed: use datetime instead of transaction_date for month grouping
    $monthKey = date('F-Y', strtotime($value['datetime']));
    $entiresFinal[$monthKey]['rows'][] = $value;
    $entiresFinal[$monthKey]['totals']['credit'] += $value['creditAmount'];
    $entiresFinal[$monthKey]['totals']['debit']  += $value['debitAmount'];
    $totals['credit'] += $value['creditAmount'];
    $totals['debit']  += $value['debitAmount'];
}

$headers     = array();
$columns     = array();
$orientation = 'P';
$largeFont   = false;
$srNo        = true;
$mediumFont  = false;

$store = [];
$shopAccounts = new ShopAccounts();
$accountsData = $shopAccounts->getSAs($shop['id']);
foreach ($accountsData as $a) {
    $store[$a['key_value']] = $a['account_id'];
}
$reportTitle = $shop['full_name'] . ' - ' . $shop['city'];
$subtitle    = "Payment Details for " . $entries['first']['title'];

ob_start();
?>
<?php if ($layout->show('shop_name')) { ?><h1 style="text-align: center; margin-bottom: 10px"><?php echo $reportTitle; ?></h1><?php } ?>
<?php if ($layout->show('title')) { ?><h2 style="text-align: center; margin-top: 10px; margin-bottom: 10px"><?php echo $layout->title($subtitle); ?></h2><?php } ?>
<?php echo $layout->text('header_text'); ?>
<?php
$header = ob_get_contents();
ob_clean();
ob_start();
?>
<style>
    table {
        font-size: 12px;
    }

    body {
        font: 16pt Arial, sans-serif;
        line-height: 1.3;
    }

    td {
        padding: 5px 5px;
    }

    <?php if ($report == 'dataCollection' || $report == 'idcards_list') { ?>td {
        height: 32px;
        white-space: nowrap;
    }

    <?php }
    if ($largeFont) { ?>td {
        font-size: 25px;
        padding: 7px 15px;
        font-family: Calibri, sans-serif;
        white-space: nowrap;
    }

    <?php }
    if ($mediumFont) { ?>td {
        font-size: 15px;
        padding: 4px 5px;
        font-family: Calibri, sans-serif;
        white-space: nowrap;
    }

    <?php } ?>h1 {
        font-size: 20pt;
    }

    <?php if ($orientation == 'L' && !$params['pdf']) { ?>@page {
        size: Legal landscape;
    }

    <?php } ?>
</style>

<table width="100%" style="border-collapse: collapse" border="0">
    <thead>
        <?php if ($layout->show('tot_opening')) { ?><tr>
            <th style="border: 1px solid">Opening Balance</th>
            <th style="border: 1px solid"><?php echo number_format($entries['first']['previousBalance']); ?></th>
        </tr><?php } ?>
        <?php if ($layout->show('tot_closing')) { ?><tr>
            <th style="border: 1px solid">Closing Balance</th>
            <th style="border: 1px solid"><?php echo number_format($entries['last']['balance']); ?></th>
        </tr><?php } ?>
        <?php if ($layout->show('tot_debit')) { ?><tr>
            <th style="border: 1px solid">Total Debit</th>
            <th style="border: 1px solid"><?php echo number_format($totals['debit']); ?></th>
        </tr><?php } ?>
        <?php if ($layout->show('tot_credit')) { ?><tr>
            <th style="border: 1px solid">Total Credit</th>
            <th style="border: 1px solid"><?php echo number_format($totals['credit']); ?></th>
        </tr><?php } ?>
    </thead>
</table>

<?php foreach ($entiresFinal as $key => $rows) { ?>
    <table id="resultTable" width="100%" style="border-collapse: collapse" border="0">
        <thead>
            <?php if ($layout->show('month')) { ?><tr>
                <th style="border-width: 0; font-size: 14px; font-style: italic; font-family: 'Times New Roman', Times, serif; line-height: 1.8" colspan="<?php echo $layout->visibleColumns(); ?>">
                    Payment Details for the month of <?php echo $key; ?>
                </th>
            </tr><?php } ?>
            <tr>
                <?php if ($layout->show('col_sr')) { ?><th style="border: 1px solid">Sr.#</th><?php } ?>
                <?php if ($layout->show('col_date')) { ?><th style="border: 1px solid">Date</th><?php } ?>
                <th style="border: 1px solid">Narration</th>
                <?php if ($layout->show('col_debit')) { ?><th style="border: 1px solid">Debit</th><?php } ?>
                <?php if ($layout->show('col_credit')) { ?><th style="border: 1px solid">Credit</th><?php } ?>
                <?php if ($layout->show('col_balance')) { ?><th style="border: 1px solid">Balance</th><?php } ?>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($rows['rows'] as $k => $v) { ?>
                <tr>
                    <?php if ($layout->show('col_sr')) { ?><td style="border: 1px solid"><?php echo ($k + 2); ?></td><?php } ?>
                    <!-- Changed: display datetime instead of transaction_date -->
                    <?php if ($layout->show('col_date')) { ?><td style="border: 1px solid"><?php echo date('d/m/Y', strtotime($v['datetime'])); ?></td><?php } ?>
                    <td style="border: 1px solid"><?php echo $v['v_description']; ?></td>
                    <?php if ($layout->show('col_debit')) { ?><td style="border: 1px solid" align="right"><?php echo number_format($v['debitAmount']); ?></td><?php } ?>
                    <?php if ($layout->show('col_credit')) { ?><td style="border: 1px solid" align="right"><?php echo number_format($v['creditAmount']); ?></td><?php } ?>
                    <?php if ($layout->show('col_balance')) { ?><td style="border: 1px solid" align="right"><?php echo number_format($v['balance']); ?></td><?php } ?>
                </tr>
            <?php } ?>
        </tbody>
        <?php if ($layout->show('tot_month')) { ?><tfoot>
            <tr>
                <th colspan="<?php echo $layout->visibleColumns(['col_sr', 'col_date', 'col_item']); ?>" align="right">Totals</th>
                <?php if ($layout->show('col_debit')) { ?><th align="right"><?php echo number_format($rows['totals']['debit']); ?></th><?php } ?>
                <?php if ($layout->show('col_credit')) { ?><th align="right"><?php echo number_format($rows['totals']['credit']); ?></th><?php } ?>
                <?php if ($layout->show('col_balance')) { ?><th></th><?php } ?>
            </tr>
        </tfoot><?php } ?>
    </table>
<?php } ?>
<?php echo $layout->text('footer_text'); ?>

<?php
$html = ob_get_contents();
ob_clean();

$footer = $layout->show('print_date') ? 'Today: ' . date('d-m-Y h:i:s') : '';
if ($preview) {
    echo PrintSettings::previewPage($header, $html, $footer);
    exit;
}
$mpdf = new mPDF('c', 'A4', null, 10, 10, 10, 35 + 5 * $layout->textLines('header_text'));
$mpdf->setHeader($header);
$mpdf->setFooter($footer);
$mpdf->WriteHTML($html);

$mpdf->Output($shop['full_name'] . '-Balances.pdf', 'I');
exit;
?>