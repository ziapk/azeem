<?php
include_once dirname(__FILE__) . '/../include/settings.php';
global $shop;
$id = !empty($_GET['id']) ? $_GET['id'] : 0;
$siteUrl = 'https://azeem.reclinesolutions.com/';
if (empty($id)) {
    echo "Invalid data";
}
$details = !empty($_GET['detail']) && $_GET['detail'] == 'true' ? true : false;
$largeView = !empty($_GET['largeView']) && $_GET['largeView'] == 'large' ? true : false;
$layout = PrintSettings::load($largeView ? 'return_large' : 'return_small', $shop['id']);
$ordersObj = new Orders();
$order = $ordersObj->getReturnOrder($id, true);
$customers = new DoubleEntry();

$blc = $customers->getOpeningBalance($order['customer']['account_id'], ($order['order']['is_supplier'] == 2 ? 's' : 'c'));


$gst = 0;
$service_charges = 0;
$price = 0;
$aprice = 0;

$invDiscount = $order['order']['discount'];
if (!empty($order['order']['amount'])) {
    $gst = round($order['order']['amount'] * ($order['order']['gst'] / 100));
    $service_charges = round($order['order']['amount'] * ($order['order']['service_charges'] / 100));
    $price = $order['order']['amount'] - $invDiscount + $gst + $service_charges;
}


$currentBalance = $blc['balance'];
$balance = $price - $order['order']['payment_amount'] - $order['order']['payment_with_credit'];

?>
<link href="https://fonts.googleapis.com/css?family=Courgette&display=swap" rel="stylesheet">
<?php

$foodpanda = $order['customer'];

$a = [];
if (!empty($shop['phoneNumber1'])) {
    array_push($a, $shop['phoneNumber1']);
}
if (!empty($shop['phoneNumber2'])) {
    array_push($a, $shop['phoneNumber2']);
}
if (!empty($shop['phoneNumber3'])) {
    array_push($a, $shop['phoneNumber3']);
}
$result = array_filter($a, 'strlen');

$configs = ['title' => 'Purchase Return Invoice', 'label' => 'Supplier', 'sign_label' => 'Supplier\'s Sign'];

if ($order['order']['return_type'] == 1) {
    $configs['title'] = 'Sales Return Invoice';
    $configs['label'] = 'Customer';
    $configs['sign_label'] = 'Customer\'s Sign';
}

if ($largeView) {
    $distTotal = 0;
    $qty = 0; ?>
    <style>
        body {
            margin: 0;
        }

        .recipt>table {
            font-size: 12px;
            font-family: inherit;
        }

        .recipt {
            font-family: Tahoma;
            text-align: center;
            line-height: 1.5;
            padding-top: 0;
            width: 260px;
            margin: 0 auto;
            font-size: 12px;
        }

        .recipt.large {
            width: auto;
        }

        h3 {
            margin: 0;
            line-height: 1
        }

        .recipt-table {
            border-collapse: collapse;
            font-family: Tahoma;
            font-size: inherit;
        }

        .recipt-table th,
        .recipt-table td {
            border: 1px solid;
        }

        p {
            font-family: Tahoma;
            font-style: normal;
            line-height: 1.3
        }

        .no-border {
            border: 0;
        }

        th {
            padding: 4px 5px;
        }

        td {
            padding: 4px 5px;
            text-align: center;
        }

        .text-left {
            text-align: left;
        }

        .text-right {
            text-align: right;
        }

        .thead {
            font-weight: 600
        }

        footer {
            position: fixed;
            bottom: 0;
            right: 0;
            left: 0;
            font-size: 12px;
        }

        .mt-5 {
            margin-top: 5px;
            margin-bottom: 5px;
        }

        .mt-0 {
            margin-top: 0;
        }

        .mb-0 {
            margin-bottom: 0;
        }

        .head h3 {
            font-size: 1.75em;
        }

        .ref,
        .date,
        .head p {}

        .head {
            margin: 0;
        }

        .pull-left {
            float: left;
        }

        .pull-right {
            float: right;
        }

        .border {
            border-bottom: 1px solid #333;
        }

        .table th {
            padding-right: 10px;
            /* height: 30px; */
        }

        .table {
            text-align: left;
            margin-bottom: 20px;
            font-size: inherit;
        }

        @page {
            @bottom-left {
                content: counter(page) "/" counter(pages);
            }
        }
    </style>
    <div class="recipt large">
        <table width="100%" cellspading="0" cellspacing="0">
            <thead>
                <tr>
                    <th style="padding: 0">
                        <?php $net = abs(($price)); ?>
                        <table class="table head text-left" style="width: 100%; margin: 0" cellspading="0" cellspacing="0">
                            <tr>
                                <td class="text-left" width="250">
                                    <div>
                                        <div style="padding-top: 10px">
                                            <?php if ($layout->show('shop_name')) { ?><h3><?php echo strtoupper($shop['full_name']); ?></h3><?php } ?>
                                            <p class="mt-0 mb-0"><?php if ($layout->show('address')) { ?><?php echo $shop['location']; ?>, <?php echo $shop['city']; ?> <br><?php } ?>
                                                <?php if ($layout->show('phones')) { ?><strong><small><?php echo implode(", ", $result); ?></small></strong><?php } ?>
                                            </p>
                                            <div>
                                            </div>
                                </td>
                                <td>
                                    <?php if ($layout->show('title')) { ?><h2 style="margin: 0 0 10px"><?php echo $layout->title($configs['title']); ?></h2><?php } ?>
                                    <?php if ($layout->show('ref')) { ?><span style="font-weight: bold; font-size: 14px;">Ref.# <?php echo $_GET['id']; ?></span><?php } ?>
                                </td>
                                <td class="text-right" width="250">
                                    <?php if ($layout->show('logo')) { ?><img width="120" height="60" style="vertical-align: middle; margin-right: 5px; filter: grayscale(100%);" src="<?php echo $siteUrl; ?>assets/clients/<?php echo $shop['image']; ?>" /><?php } ?>
                                </td>
                            </tr>
                        </table>
                        <table class="table" style="width: 100%; margin: 0" cellspading="0" cellspacing="0">
                            <tr>
                                <?php if ($layout->show('party')) { ?><td width="60" class="text-left"><?php echo $configs['label']; ?>:</td>
                                <th><?php echo !empty($order['order']['customer_name']) ? $order['order']['customer_name'] : $foodpanda['full_name']; ?></th><?php } else { ?><th></th><?php } ?>
                                <?php if ($layout->show('date')) { ?><td width="120" class="text-right">Date Time</td>
                                <td width="160" class="text-right"><?php echo dbDateToClient($order['order']['datetime']); ?></td><?php } ?>
                            </tr>
                        </table>
<?php echo $layout->text('header_text'); ?>
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td style="padding: 0">
                        <table class="recipt-table" width="100%" cellpadding="0" cellspacing="0">
                            <thead>
                                <tr>
                                    <?php if ($layout->show('col_sr')) { ?><th width="40" class="text-left thead">Sr.#</th><?php } ?>
                                    <?php if ($layout->show('col_code')) { ?><th width="40" class="text-left thead">Code</th><?php } ?>
                                    <th class="text-left thead"<?php echo $layout->itemSpan(); ?>>Item</th>
                                    <?php if ($layout->show('col_qty')) { ?><th width="40" class="thead">Qty</th><?php } ?>
                                    <?php if ($layout->show('col_price')) { ?><th width="50" class="thead">U. Price</th><?php } ?>
                                    <?php if ($layout->show('col_dprice')) { ?><th width="50" class="thead">D. Price</th><?php } ?>
                                    <?php if ($layout->show('col_dpercent')) { ?><th width="40" class="thead">D. %</th><?php } ?>
                                    <?php if ($layout->show('col_total')) { ?><th width="50" class="text-right thead">Total</th><?php } ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($order['order_items'] as $key => $item) {
                                    $cprice = $item['price'] - $item['discount'];
                                    $discountTotal = (!empty($item['discount'])) ? $item['discount'] : 0;
                                    // Summed here, not inside a cell: totals must not depend on which columns are shown.
                                    $aprice += $item['quantity'] * $item['price'];
                                    $distTotal += $item['quantity'] * $discountTotal;
                                    $qty += $item['quantity'];
                                ?>
                                    <tr>
                                        <?php if ($layout->show('col_sr')) { ?><td class="text-left"><?php echo $key + 1; ?></td><?php } ?>
                                        <?php if ($layout->show('col_code')) { ?><td class="text-left" style="padding: 0 6px"><?php echo $item['product_id']; ?></td><?php } ?>
                                        <td class="text-left"<?php echo $layout->itemSpan(); ?>>
                                            <?php echo $item['product_title']; ?>
                                            <?php if ($layout->show('bundles')) { ?><span style="float: right;"><?php echo !empty($item['pack_qty']) ? '<strong>Bundles: ' . $item['pack_qty'] . 'x' . $item['pack_size'] . (!empty($item['unpack_qty']) ? '+' . $item['unpack_qty'] : '') . '</strong>' : null; ?></span><?php } ?>
                                        </td>
                                        <?php if ($layout->show('col_qty')) { ?><td class="text-right"><?php echo abs($item['quantity']); ?></td><?php } ?>
                                        <?php if ($layout->show('col_price')) { ?><td class="text-right"><?php echo number_format(abs($item['price'])); ?></td><?php } ?>
                                        <?php if ($layout->show('col_dprice')) { ?><td class="text-right"><?php echo number_format($cprice); ?></td><?php } ?>
                                        <?php if ($layout->show('col_dpercent')) { ?><td class="text-right"><?php echo $item['discount_value'] . ($item['discount_type'] == 1 ? '' : ' FIX'); ?></td><?php } ?>
                                        <?php if ($layout->show('col_total')) { ?><td class="text-right"><?php echo number_format(abs($item['quantity'] * $cprice)); ?></td><?php } ?>
                                    </tr>
                                    <?php if (!empty($item['description']) && $layout->show('item_note')) { ?>
                                        <tr>
                                            <th colspan="2">--</th>
                                            <td colspan="6" style="text-align: left"><?php echo $item['description']; ?></td>
                                        </tr>
                                    <?php } ?>
                                <?php } ?>
                                <?php
                                echo $layout->quantityRow(abs($qty), number_format(abs($aprice)), 8);

                                $currentHtml = '';
                                if ($layout->show('tot_current') && empty($foodpanda['is_default'])) {
                                    $currentHtml = '<td width="120">Current Balance:</td><th width="60" style="text-align: right">' . number_format($currentBalance, 0) . '</th>';
                                }
                                $left = $currentHtml === '' ? '' : '<table class="table" style="border-collapse: collapse; margin: 0 auto;"><tr>' . $currentHtml . '</tr></table>';
                                $rows = [];
                                if ($layout->show('tot_add_discount')) {
                                    $rows[] = ['Additional Discount', number_format(abs($order['order']['discount']))];
                                }
                                if ($layout->show('tot_discount')) {
                                    $rows[] = ['Total Discount', number_format(abs($order['order']['discount'] + $distTotal))];
                                }
                                echo $layout->totals($left, 4, $rows, 8, 'style="border: 0; padding: 0" valign="middle"', 'th');

                                $words = $layout->show('tot_words') ? 'Net in words: ' . convertNumberToWord($net) : '';
                                $rows = $layout->show('tot_net') ? [['Net Invoice', number_format(abs($net))]] : [];
                                echo $layout->totals($words, 4, $rows, 8, 'style="border: 0; font-weight: 600; text-align: right"');
                                ?>
                                <tr class="no-border">
                                    <th rowspan="3" style="border: 0; vertical-align: top" colspan="4" class="text-right">

                                    </th>
                                </tr>
                                <?php if (!empty($order['order']['paid_amount'])) { ?>

                                    <tr class="no-border">
                                        <th class="text-right ref" style="border: 0" colspan="3">Amount Paid</th>
                                        <th class="text-right ref"><?php echo number_format(abs(($order['order']['paid_amount']))); ?></th>
                                    </tr>
                                    <tr class="no-border">
                                        <td class="text-right ref" style="border: 0" colspan="3">Balance</td>
                                        <th class="text-right ref"><?php echo number_format(abs(($balance))); ?></th>
                                    </tr>
                                <?php } ?>
                                </tfoot>
                        </table>
                    </td>
                </tr>
            </tbody>
        </table>
        <?php echo $layout->text('footer_text'); ?>
<?php if ($layout->show('credit')) { ?>
<footer>
            Powered by: Zia ur Rehman Ph.# <strong>03245120412</strong>
        </footer>
<?php } ?>
    </div>
<?php
} else {
?>
    <style>
        body {
            margin: 0;
        }

        .recipt {
            font-family: Tahoma;
            text-align: center;
            font-size: 14px;
            line-height: 1.5;
            padding-top: 0;
            width: 260px;
            margin: 0 auto;
        }

        h3 {
            margin: 0;
            line-height: 1
        }

        table {
            border-collapse: collapse;
            font-size: 12px;
            font-family: Tahoma;
        }

        tr {
            border-bottom: 1px dashed
        }

        p {
            font-family: Tahoma;
            font-style: normal;
            line-height: 1.3
        }

        .no-border {
            border: 0;
        }

        th {
            padding: 0 0 3px;
        }

        td {
            padding: 3px 0;
            text-align: center;
        }

        .text-left {
            text-align: left;
        }

        .text-right {
            text-align: right;
        }

        .thead {
            font-size: 10px;
            font-weight: 600
        }

        .mt-5 {
            margin-top: 5px;
            margin-bottom: 5px;
        }

        .mt-0 {
            margin-top: 0;
        }

        .head h3 {
            font-size: 1.75em;
        }

        .ref,
        .date,
        .head p {
            font-size: 12px;
        }

        .head {
            margin: 0;
        }

        .pull-left {
            float: left;
        }

        .pull-right {
            float: right;
        }
    </style>
    <div class="recipt">
        <div class="head">
            <div style="display: flex; text-align: left;">
                <?php if ($layout->show('logo')) { ?><img width="60" height="60" style="vertical-align: middle; margin-right: 5px; filter: grayscale(100%);" src="<?php echo SITE_URL; ?>assets/clients/<?php echo $shop['image']; ?>" /><?php } ?>
                <div style="padding-top: 10px">
                    <?php if ($layout->show('shop_name')) { ?><h3><?php echo strtoupper($shop['full_name']); ?></h3><?php } ?>
                    <p class="mt-0"><?php if ($layout->show('address')) { ?><?php echo $shop['location']; ?>, <?php echo $shop['city']; ?> <br><?php } ?>
                        <?php if ($layout->show('phones')) { ?><strong><small><?php echo implode(", ", $result); ?></small></strong><?php } ?>
                    </p>
                    <div>
                    </div>

                </div>
                <?php if ($layout->show('party')) { ?><span class="pull-left ref"><span style="font-size: 10px">Customer Name:</span> <strong><?php echo !empty($order['order']['customer_name']) ? $order['order']['customer_name'] : $foodpanda['full_name']; ?></strong></span><?php } ?>
                <div style="clear: both;"></div>
                <?php if ($layout->show('ref')) { ?><span class="pull-left ref">Ref. RSV0<?php echo $_GET['id']; ?></span><?php } ?>
                <?php if ($layout->show('date')) { ?><span class="pull-right date"><?php echo date('d/m/Y H:i', strtotime($order['order']['created_at'])); ?></span><?php } ?>
<?php if ($layout->text('header_text')) { echo '<div style="clear: both;"></div>' . $layout->text('header_text'); } ?>
                <table width="100%" cellpadding="0" cellspacing="0">
                    <thead>
                        <tr>
                            <th class="text-left thead"<?php echo $layout->itemSpan(); ?>></th>
                            <?php if ($layout->show('col_price')) { ?><th width="45" class="thead">Price</th><?php } ?>
                            <?php if ($layout->show('col_dprice')) { ?><th width="45" class="thead">D.Price</th><?php } ?>
                            <?php if ($layout->show('col_qty')) { ?><th width="20" class="thead">Qty</th><?php } ?>
                            <?php if ($layout->show('col_total')) { ?><th class="text-right thead" width="45">Total</th><?php } ?>
                            <?php if ($layout->show('col_dtotal')) { ?><th class="text-right thead" width="45">D.Total</th><?php } ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $totalDist = $order['order']['discount'];
                        foreach ($order['order_items'] as $item) {
                            // Gross Total is the sum of the line Totals printed below, so it
                            // has to add up on every return. It used to sit behind the
                            // show_discount guard — and `return_orders` has no show_discount
                            // column at all, so that test was never true and EVERY return
                            // receipt printed "Gross Total 0" while each line showed its own
                            // total. Only the discount tally stays behind the guard.
                            $aprice += $item['quantity'] * ($item['price']);
                            if (!empty($order['order']['show_discount'])) {
                                $totalDist += $item['discount'] * $item['quantity'];
                            }
                        ?>
                            <tr style="border: 0">
                                <td class="text-left" colspan="6" style="font-size: 10px"><strong style="font-weight: 700"><?php echo $item['product_id']; ?></strong> | <?php echo !empty($item['description']) ? $item['description'] : $item['product_title']; ?></td>
                            </tr>
                            <tr style="font-weight: bold">
                                <td class="text-left"<?php echo $layout->itemSpan(); ?>></td>
                                <?php if ($layout->show('col_price')) { ?><td style="padding: 0 3px"><?php echo abs($item['price']); ?></td><?php } ?>
                                <?php if ($layout->show('col_dprice')) { ?><td style="padding: 0 3px"><?php echo abs($item['price'] - $item['discount']); ?></td><?php } ?>
                                <?php if ($layout->show('col_qty')) { ?><td style="padding: 0 3px"><?php echo abs($item['quantity']); ?></td><?php } ?>
                                <?php if ($layout->show('col_total')) { ?><td style="padding: 0 3px" class="text-right"><?php echo abs(($item['quantity'] * ($item['price']))); ?></td><?php } ?>
                                <?php if ($layout->show('col_dtotal')) { ?><td style="padding: 0 3px" class="text-right"><?php echo abs(($item['quantity'] * ($item['price'] - $item['discount']))); ?></td><?php } ?>
                            </tr>
                        <?php } ?>
                        <?php
                        $rows = [];
                        if ($layout->show('tot_invoice')) {
                            $rows[] = ['Gross Total', abs($aprice)];
                        }
                        if ($layout->show('tot_discount')) {
                            $rows[] = ['Disc', abs($totalDist), 'th'];
                        }
                        if ($layout->show('tot_net')) {
                            $rows[] = ['Net Total', abs($price)];
                        }
                        echo $layout->totals('', 3, $rows, 6);
                        ?>
                        <?php if (!empty($order['order']['payment_amount'])) { ?>

                            <tr class="no-border">
                                <td class="text-right ref" colspan="5">Deposit</td>
                                <th class="text-right ref"><?php echo abs(($order['order']['payment_amount'])); ?></th>
                            </tr>
                            <tr class="no-border">
                                <td class="text-right ref" colspan="5">Balance</td>
                                <th class="text-right ref"><?php echo abs(($balance)); ?></th>
                            </tr>
                        <?php } ?>
                        </tfoot>
                </table>
                <?php echo $layout->text('footer_text'); ?>
<?php if ($layout->show('credit')) { ?>
<footer>
                    Powered by: Zia ur Rehman Ph.# <strong>03245120412</strong>
                </footer>
<?php } ?>
            </div>
        <?php } ?>
        <?php if (!$details) { ?>
            <script>
                window.print();
                window.onafterprint = function() {
                    window.close();
                }
            </script>
        <?php } ?>