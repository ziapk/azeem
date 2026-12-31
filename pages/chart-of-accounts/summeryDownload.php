<?php
session_start();
include_once dirname(__FILE__) . '/../../include/settings.php';
include_once dirname(__FILE__) . '/../../../portal/mpdf/mpdf.php';


$dentry = new DoubleEntry();
$layout = PrintSettings::load('ledger_party', $shop['id']);
$result = array_filter([$shop['phoneNumber1'], $shop['phoneNumber2'], $shop['phoneNumber3']], 'strlen');
$user = [];
$type = 's';
if ($_GET['t'] == 'c') {
    $type = 'c';
    $customers = new Customers();
    $user = $customers->getUserByAccount($_GET['id']);
} elseif ($_GET['t'] == 's') {
    $suppliers = new Suppliers();
    $user = $suppliers->getUserByAccount($_GET['id']);
} elseif ($_GET['t'] == 'e') {
    $expenses = new Categories();
    $user = $expenses->expenseByAccount($_GET['id']);
}

$journel = $dentry->getLedgerByAccountForSummary(['account_id' => $_GET['id'], 'type' => $type, 'user' => $user['account']]);
$summery = $journel['summery'];

// Settings page preview: same content as the PDF, first entries only.
$preview = !empty($_GET['preview']);
if ($preview) {
    $journel['rows'] = array_slice($journel['rows'], 0, 50);
}

$paid = $summery['paid'];
$amount = $summery['due'];
$balance = $summery['balance'];

ob_start();
?>
<link rel="stylesheet" href="<?php echo SITE_URL; ?>assets/css/bootstrap.min.css">
<style>
    td,
    th {
        padding: 3px 10px
    }
</style>
<table width="100%" border="1">
    <thead>
        <tr>
            <?php if ($layout->show('col_tid')) { ?><th>T.ID</th><?php } ?>
            <?php if ($layout->show('col_date')) { ?><th>Date</th><?php } ?>
            <?php if ($layout->show('col_order')) { ?><th>Order ID</th><?php } ?>
            <?php if ($layout->show('col_ref')) { ?><th>Ref.#</th><?php } ?>
            <th>Description</th>
            <?php if ($layout->show('col_type')) { ?><th>Entry Type</th><?php } ?>
            <?php if ($layout->show('col_debit')) { ?><th>Debit</th><?php } ?>
            <?php if ($layout->show('col_credit')) { ?><th>Credit</th><?php } ?>
            <?php if ($layout->show('col_balance')) { ?><th>Running Balance</th><?php } ?>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($journel['rows'] as $key => $value) { ?>
            <tr>
                <?php if ($layout->show('col_tid')) { ?><td><?php echo $value['transaction_id']; ?></td><?php } ?>
                <?php if ($layout->show('col_date')) { ?><td><?php echo $value['transaction_date']; ?></td><?php } ?>
                <?php if ($layout->show('col_order')) { ?><td><?php echo $value['order_ref']; ?></td><?php } ?>
                <?php if ($layout->show('col_ref')) { ?><td><?php echo $value['reference']; ?></td><?php } ?>
                <td><?php echo $value['v_description']; ?></td>
                <?php if ($layout->show('col_type')) { ?><td><?php echo $value['transsaction_type']; ?></td><?php } ?>
                <?php if ($layout->show('col_debit')) { ?><td style="text-align: right;"><?php echo number_format($value['debitAmount'], 0); ?></td><?php } ?>
                <?php if ($layout->show('col_credit')) { ?><td style="text-align: right;"><?php echo number_format($value['creditAmount'], 0); ?></td><?php } ?>
                <?php if ($layout->show('col_balance')) { ?><td style="text-align: right; <?php if ($value['balance'] < 0) {
                                                    echo "color: red";
                                                } ?>"><?php echo number_format($value['balance'], 0); ?></td><?php } ?>
            </tr>
        <?php } ?>
    </tbody>
</table>
<?php echo $layout->text('footer_text'); ?>
<?php
$html = ob_get_contents();
ob_clean();

ob_start();
?>
<table width="100%">
    <tr>
        <td style="padding-top: 10px">
            <?php if ($layout->show('shop_name')) { ?><span style="font-size: 20px; font-weight: bold"><?php echo strtoupper($shop['full_name']); ?></span><?php } ?><br />
            <?php if ($layout->show('address')) { ?><?php echo $shop['location']; ?>, <?php echo $shop['city']; ?> <br><?php } ?>
            <?php if ($layout->show('phones')) { ?><strong><small><?php echo implode(", ", $result); ?></small></strong><?php } ?>
        </td>
        <td style="text-align: right"><?php if ($layout->show('logo')) { ?><img width="120" height="60" style="vertical-align: middle; margin-right: 5px; filter: grayscale(100%);" src="<?php echo SITE_URL; ?>assets/clients/<?php echo $shop['image']; ?>" /><?php } ?></td>
    </tr>
    <?php if ($layout->show('title')) { ?><tr>
        <th colspan="2" style="font-size: 1.5em;">
            <?php echo $layout->title('Account Summary'); ?> <?php echo $order['order']['status'] == 1 ? '(Parked Invoice)' : null ?>
        </th>
    </tr><?php } ?>
</table>
<?php echo $layout->text('header_text'); ?>
<table width="100%">
    <tr>
        <td valign="top" style="padding-top: 10px">
            <?php if ($layout->show('party')) { ?><?php echo $user['full_name']; ?> <br />
            <?php echo $user['address']; ?><?php } ?>
        </td>
        <td width="300">
            <table width="100%">
                <?php if ($layout->show('tot_opening')) { ?><tr>
                    <td>Opening Balance:</td>
                    <td style="text-align: right; font-weight: bold" width="140"><?php echo number_format($user['account']['opening_balance'], 0); ?><br /></td>
                </tr><?php } ?>
                <?php if ($layout->show('tot_amount')) { ?><tr>
                    <td>Total Amount:</td>
                    <td style="text-align: right; font-weight: bold"><?php echo number_format($amount, 0); ?><br /></td>
                </tr><?php } ?>
                <?php if ($layout->show('tot_paid')) { ?><tr>
                    <td>Total Paid:</td>
                    <td style="text-align: right; font-weight: bold"><?php echo number_format($paid, 0); ?><br /></td>
                </tr><?php } ?>
                <?php if ($layout->show('tot_closing')) { ?><tr>
                    <td>Closing Balance:</td>
                    <td style="text-align: right; font-weight: bold"><?php echo number_format($balance, 0); ?></td>
                </tr><?php } ?>
            </table>

        </td>
    </tr>
</table>
<?php
$header = ob_get_contents();
ob_clean();
// echo $html;
$footer = $layout->show('print_date') ? 'Today: ' . date('d-m-Y h:i:s') : '';
if ($preview) {
    echo PrintSettings::previewPage($header, $html, $footer);
    exit;
}
$mpdf = new mPDF('c', 'A4', null, 10, 10, 10, 65 + 5 * $layout->textLines('header_text'));
$mpdf->setHeader($header);
$mpdf->setFooter($footer);
$mpdf->WriteHTML($html);

$mpdf->Output($user['full_name'] . '-Ledger.pdf', 'I');
exit;
?>