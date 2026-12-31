<?php
include_once dirname(__FILE__) . '/../include/settings.php';
global $shop;

$siteUrl = 'https://azeem.reclinesolutions.com/';

$id = !empty($_GET['id']) ? $_GET['id'] : 0;
if (empty($id)) {
    echo "Invalid data";
}
$details = !empty($_GET['detail']) && $_GET['detail'] == 'true' ? true : false;
$largeView = !empty($_GET['largeView']) && $_GET['largeView'] == 'large' ? true : false;
$layout = PrintSettings::load($largeView ? 'sale_large' : 'sale_small', $shop['id']);
$ordersObj = new Orders();
$order = $ordersObj->getOrder($id, true);
$customers = new DoubleEntry();
$blc = $customers->getOpeningBalance($order['customer']['account_id'], 'c');

$gst = 0;
$service_charges = 0;
$price = 0;
$aprice = 0;

// Tax and balance come from billTotals() in include/settings.php so the invoice
// prices the bill exactly as Orders::prepareOrder saved it. $price stays
// "gross + tax" because the discount is subtracted again where $net is worked out.
$totals = orderTotals($order['order']);
if (!empty($order['order']['price'])) {
    $gst = $totals['gst'];
    $service_charges = $totals['service_charges'];
    $price = $order['order']['price'] + $gst + $service_charges;
}

$currentBalance = $blc['balance'];
$balance = $totals['balance'];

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
if ($largeView) {

    $cashInvoice = "Cash Invoice";

    if (!empty($order['order']['price']) && empty($order['order']['paid_amount'])) {
        $cashInvoice = "Credit Invoice";
    }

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

        .recipt-table th {
            padding: 3px 4px;
        }

        .recipt-table td {
            padding: 2px 4px;
        }

        td {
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
            /* font-family: 'Courgette', cursive; */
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
                        <?php $net = abs(($price - $order['order']['discount']));
                        ?>

                        <table class="table head text-left" style="width: 100%; margin: 0" cellspading="0" cellspacing="0">
                            <tr>
                                <td class="text-left" width="250">
                                    <?php if ($layout->show('shop_name')) { ?><h3>
                                        <div><?php echo strtoupper($shop['full_name']); ?>
                                    </h3><?php } ?>
                                    <p class="mt-0 mb-0"><?php if ($layout->show('address')) { ?><?php echo $shop['location']; ?>, <?php echo $shop['city']; ?> <br><?php } ?>
                                        <?php if ($layout->show('phones')) { ?><strong><?php echo implode(", ", $result); ?></strong><?php } ?>
                                    </p>
                                    <div>
                                </td>
                                <td>
                                    <?php if ($layout->show('title')) { ?><h2 style="margin: 0 0 5px"><?php echo $layout->title($cashInvoice); ?></h2><?php } ?>
                                    <?php if ($layout->show('ref')) { ?><span style="font-weight: bold; font-size: 14px;">Bill Ref. <?php echo $shop['invoice_prefix'] . $order['order']['order_custom_id']; ?></span><?php } ?>
                                </td>
                                <td class="text-right" width="250">
                                    <?php if ($layout->show('logo')) { ?><img width="120" height="60" style="vertical-align: middle; filter: grayscale(100%);" src="<?php echo $siteUrl; ?>assets/clients/<?php echo $shop['image']; ?>" /><?php } ?>
                                </td>
                            </tr>
                        </table>
                        <table class="table" style="width: 100%; margin: 0;" cellspading="0" cellspacing="0">
                            <tr>
                                <?php if ($layout->show('party')) { ?><td width="60" class="text-left">Name:</td>
                                <th><?php echo !empty($order['order']['customer_name']) ? $order['order']['customer_name'] : $foodpanda['full_name']; ?></th><?php } else { ?><th></th><?php } ?>
                                <?php if ($layout->show('date')) { ?><td width="120" class="text-right">Date Time</td>
                                <td width="160" class="text-right"><?php echo dbDateToClient($order['order']['created_at']); ?></td><?php } ?>
                            </tr>
                        </table>
<?php echo $layout->text('header_text'); ?>
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td style="padding: 0;">
                        <table class="recipt-table" width="100%" cellpadding="0" cellspacing="0">
                            <thead>
                                <tr>
                                    <?php if ($layout->show('col_sr')) { ?><th width="30" class="text-left thead">Sr.#</th><?php } ?>
                                    <?php if ($layout->show('col_code')) { ?><th width="40" class="text-left thead">Code</th><?php } ?>
                                    <th class="text-left thead"<?php echo $layout->itemSpan(); ?>>Item</th>
                                    <?php if ($layout->show('col_qty')) { ?><th width="40" class="thead">Qty</th><?php } ?>
                                    <?php if ($layout->show('col_price')) { ?><th width="50" class="thead">U. Price</th><?php } ?>
                                    <?php if ($layout->show('col_dpercent')) { ?><th width="50" class="thead">D. %</th><?php } ?>
                                    <?php if ($layout->show('col_dprice')) { ?><th width="50" class="thead">D. Price</th><?php } ?>
                                    <?php if ($layout->show('col_total')) { ?><th width="50" class="text-right thead">Total</th><?php } ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($order['order_items'] as $key => $item) {
                                    if ($item['product_type'] == 5) {
                                        continue;
                                    }
                                    // Summed here, not inside a cell: totals must not depend on which columns are shown.
                                    $aprice += $item['quantity'] * $item['price'];
                                    $distTotal += $item['quantity'] * $item['discount'];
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
                                        <?php if ($layout->show('col_price')) { ?><td class="text-right"><?php echo number_format(round(($item['price']), 2)); ?></td><?php } ?>
                                        <?php if ($layout->show('col_dpercent')) { ?><td class="text-right"><?php echo round(($item['discount'] / $item['price']) * 100, 2) . '%'; ?></td><?php } ?>
                                        <?php if ($layout->show('col_dprice')) { ?><td class="text-right"><?php echo number_format(round(($item['price'] - $item['discount']), 2)); ?></td><?php } ?>
                                        <?php if ($layout->show('col_total')) { ?><td class="text-right"><?php echo number_format(round(($item['quantity'] * ($item['price'] - $item['discount'])), 2)); ?></td><?php } ?>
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
                                    $currentHtml = '<td width="120">Current Balance:</td><th width="60" style="text-align: right">' . number_format(abs($currentBalance)) . '</th>';
                                }
                                $terms = $layout->show('terms') && !empty($shop['sale_terms_lg']) ? 'Note: ' . $shop['sale_terms_lg'] : '';
                                $left = '';
                                if ($terms !== '' || $currentHtml !== '') {
                                    $left = '<table class="table" style="border-collapse: collapse; margin: 0"><tr><td style="border: 0; font-weight: 600;">' . $terms . '</td>' . $currentHtml . '</tr></table>';
                                }
                                $rows = [];
                                if ($layout->show('tot_add_discount')) {
                                    $rows[] = ['Additional Discount', number_format(abs($order['order']['discount']))];
                                }
                                if ($layout->show('tot_discount')) {
                                    $rows[] = ['Total Discount', number_format(abs($order['order']['discount'] + $distTotal))];
                                }
                                echo $layout->totals($left, 5, $rows, 8, 'style="border: 0; padding: 0" valign="middle"', 'th');

                                $rows = [];
                                foreach ($order['order_items'] as $item) {
                                    if ($item['product_type'] == 5) {
                                        $rows[] = [$item['product_title'], number_format(abs($item['price']))];
                                    }
                                }
                                echo $layout->totals('', 5, $rows, 8);

                                $words = $layout->show('tot_words') ? 'Net in words: ' . convertNumberToWord($net) : '';
                                $rows = $layout->show('tot_net') ? [['Net Invoice', number_format(abs($net))]] : [];
                                echo $layout->totals($words, 5, $rows, 8, 'style="border: 0; font-weight: 600; text-align: right"');

                                $rows = [];
                                if ($layout->show('tot_paid')) {
                                    $rows[] = ['Amount Paid', number_format(abs($order['order']['paid_amount'])), 'th'];
                                }
                                if ($layout->show('tot_balance')) {
                                    $rows[] = ['Balance', number_format(abs($balance))];
                                }
                                echo $layout->totals('', 4, $rows, 8);
                                ?>
                            </tbody>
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

        .mb-0 {
            margin-bottom: 0;
        }

        .mb-5 {
            margin-bottom: 5px;
        }

        .head h3 {
            font-size: 1.75em;
            /* font-family: 'Courgette', cursive; */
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
                <?php if ($layout->show('logo')) { ?><img width="60" height="60" style="vertical-align: middle; margin-right: 5px; filter: grayscale(100%);" src="<?php echo $siteUrl . "assets/clients/" . $shop['image']; ?>" /><?php } ?>
                <div>
                    <?php if ($layout->show('shop_name')) { ?><h3><?php echo strtoupper($shop['full_name']); ?></h3><?php } ?>
                    <p class="mt-0 mb-0"><?php if ($layout->show('address')) { ?><?php echo $shop['location']; ?>, <?php echo $shop['city']; ?> <br><?php } ?>
                        <?php if ($layout->show('phones')) { ?><strong><small><?php echo implode(", ", $result); ?></small></strong><?php } ?>
                    </p>
                </div>
            </div>
            <?php if ($layout->show('party')) { ?><span class="pull-left ref"><strong><?php echo !empty($order['order']['customer_name']) ? $order['order']['customer_name'] : $foodpanda['full_name']; ?></strong></span><?php } ?>
            <div style="clear: both;"></div>
            <?php if ($layout->show('ref')) { ?><span class="pull-left ref">Ref. <strong><?php echo $shop['invoice_prefix'] . $order['order']['order_custom_id']; ?></strong></span><?php } ?>
            <?php if ($layout->show('date')) { ?><span class="pull-right date"><?php echo dbDateToClient($order['order']['created_at']); ?></span><?php } ?>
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
                        if ($item['product_type'] != 5) {
                            // Gross Total is the sum of the line Totals printed below, so it
                            // has to add up on every bill. It used to be accumulated inside
                            // the show_discount guard alongside $totalDist, so a bill with the
                            // discount column switched off printed "Gross Total 0" while every
                            // line still showed its own total. Only the discount tally belongs
                            // behind the switch — that is what the switch is for.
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
                    <?php }
                    } ?>
                    <?php
                    $rows = [];
                    if ($layout->show('tot_invoice')) {
                        $rows[] = ['Gross Total', abs($aprice)];
                    }
                    if ($layout->show('tot_discount')) {
                        $rows[] = ['Disc', abs($totalDist), 'th'];
                    }
                    foreach ($order['order_items'] as $item) {
                        if ($item['product_type'] == 5) {
                            $rows[] = [$item['product_title'], number_format(abs($item['price']))];
                        }
                    }
                    if ($layout->show('tot_paid')) {
                        $rows[] = ['Deposit', abs($order['order']['paid_amount'])];
                    }
                    if ($layout->show('tot_balance')) {
                        $rows[] = ['Balance', abs($balance)];
                    }
                    $terms = $layout->show('terms') && !empty($shop['sale_terms']) ? 'Note: ' . $shop['sale_terms'] : '';
                    echo $layout->totals($terms, 3, $rows, 6, 'valign="bottom" class="text-left" style="font-size: 10px; font-weight: bold; padding: 10px"');
                    ?>
                </tbody>
            </table>
            <?php echo $layout->text('footer_text'); ?>
<?php if ($layout->show('credit')) { ?>
<footer style="font-size: 10px; padding-top: 10px">
                Software Developed by: <strong>Zia ur Rehman</strong> <br /> Ph.# <strong>0324 5120412</strong>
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