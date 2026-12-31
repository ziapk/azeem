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
$layout = PrintSettings::load('purchase', $shop['id']);
$ordersObj = new Supply();
$order = $ordersObj->getOrder($id, true);
$customers = new DoubleEntry();

if ($order['order']['supplier_type'] == 2) {
    $blc = $customers->getOpeningBalance($order['customer']['account_id'], 'c');
} else {
    $blc = $customers->getOpeningBalance($order['supplier']['account_id'], 's');
}


$gst = 0;
$service_charges = 0;
$price = 0;
$aprice = 0;

if (!empty($order['order']['price'])) {
    $gst = round($order['order']['price'] * ($order['order']['gst'] / 100));
    $service_charges = round($order['order']['price'] * ($order['order']['service_charges'] / 100));
    $price = $order['order']['price'] + $gst + $service_charges;
}

$currentBalance = $blc['balance'];
$balance = $price - $order['order']['payment_amount'] - $order['order']['payment_with_credit'];

?>
<link href="https://fonts.googleapis.com/css?family=Courgette&display=swap" rel="stylesheet">
<?php

$foodpanda = !empty($order['customer']) ? $order['customer'] : $order['supplier'];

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
$distTotal = 0;
$fullTotal = 0;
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
        padding: 4px 5px;
    }

    .recipt-table td {
        padding: 4px 5px;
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

                                    <?php if ($layout->show('shop_name')) { ?><h3><?php echo strtoupper($shop['full_name']); ?></h3><?php } ?>
                                    <p class="mt-0 mb-0"><?php if ($layout->show('address')) { ?><?php echo $shop['location']; ?>, <?php echo $shop['city']; ?> <br><?php } ?>
                                        <?php if ($layout->show('phones')) { ?><strong><?php echo implode(", ", $result); ?></strong><?php } ?>
                                    </p>
                                    <div>

                            </td>
                            <td width="250">
                                <?php if ($layout->show('title')) { ?><h2 style="margin: 0 0 10px"><?php echo $layout->title('Purchase Invoice'); ?> <?php echo $order['order']['status'] == 1 ? '(Parked)' : null; ?></h2><?php } ?>
                                <?php if ($layout->show('ref')) { ?><span style="font-weight: bold; font-size: 14px;">Bill Ref. <?php echo $_GET['id'];
                                                                                            if ($order['order']['ref_no']) {
                                                                                            ?> | R:
                                    <?php echo $order['order']['ref_no'];
                                                                                            } ?></span><?php } ?>
                            </td>
                            <td class="text-right" width="250">
                                <?php if ($layout->show('logo')) { ?><img width="120" height="60" style="vertical-align: middle; filter: grayscale(100%);" src="<?php echo $siteUrl; ?>assets/clients/<?php echo $shop['image']; ?>" /><?php } ?>
                            </td>
                        </tr>
                    </table>
                    <table class="table" style="width: 100%; margin: 0" cellspading="0" cellspacing="0">
                        <tr>
                            <?php if ($layout->show('party')) { ?><td width="60" class="text-left">Name:</td>
                            <th><?php echo !empty($foodpanda['name']) ? $foodpanda['name'] : $foodpanda['full_name']; ?></th><?php } else { ?><th></th><?php } ?>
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
                <td style="padding: 0">
                    <table class="recipt-table" width="100%" cellpadding="0" cellspacing="0">
                        <thead>
                            <tr>
                                <?php if ($layout->show('col_sr')) { ?><th width="40" class="text-left thead">Sr.#</th><?php } ?>
                                <?php if ($layout->show('col_code')) { ?><th width="40" class="text-left thead">Code</th><?php } ?>
                                <th class="text-left thead"<?php echo $layout->itemSpan(); ?>>Item</th>
                                <?php if ($layout->show('col_qty')) { ?><th width="40" class="thead">Qty</th><?php } ?>
                                <?php if ($layout->show('col_price')) { ?><th width="60" class="thead">U. Price</th><?php } ?>
                                <?php if ($layout->show('col_utotal')) { ?><th width="70" class="thead">U. Total</th><?php } ?>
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
                                $cprice = !empty($item['pprice']) ? $item['pprice'] : $item['price'] / (100 / (100 - $item['discount']));
                                $discountTotal = !empty($item['pprice']) ? ($item['price'] - $item['pprice']) : (!empty($item['discount']) ? ($item['price'] / (100 / ($item['discount']))) : 0);
                                // Summed here, not inside a cell: totals must not depend on which columns are shown.
                                $aprice += $item['quantity'] * $item['price'];
                                $distTotal += $item['quantity'] * $discountTotal;
                                $qty += $item['quantity'];
                            ?>
                                <tr>
                                    <?php if ($layout->show('col_sr')) { ?><td class="text-left"><?php echo $key + 1; ?></td><?php } ?>
                                    <?php if ($layout->show('col_code')) { ?><td class="text-left" style="padding: 0 6px"><?php echo $item['product_id']; ?></td><?php } ?>
                                    <td class="text-left"<?php echo $layout->itemSpan(); ?>>
                                        <?php echo !empty($item['product_title']) ? $item['product_title'] : $item['full_name']; ?>
                                        <?php if ($layout->show('bundles')) { ?><span style="float: right;"><?php echo !empty($item['pack_qty']) ? '<strong>Bundles: ' . $item['pack_qty'] . 'x' . $item['pack_size'] . (!empty($item['unpack_qty']) ? '+' . $item['unpack_qty'] : '') . '</strong>' : null; ?></span><?php } ?>
                                    </td>
                                    <?php if ($layout->show('col_qty')) { ?><td class="text-right"><?php echo abs($item['quantity']); ?></td><?php } ?>
                                    <?php if ($layout->show('col_price')) { ?><td class="text-right"><?php echo number_format(abs($item['price'])); ?></td><?php } ?>
                                    <?php if ($layout->show('col_utotal')) { ?><td class="text-right"><?php echo number_format(abs($item['quantity'] * $item['price'])); ?></td><?php } ?>
                                    <?php if ($layout->show('col_dpercent')) { ?><td class="text-right"><?php echo number_format(abs($item['discount'])) . '%'; ?></td><?php } ?>
                                    <?php if ($layout->show('col_dprice')) { ?><td class="text-right"><?php echo $cprice; ?></td><?php } ?>
                                    <?php if ($layout->show('col_total')) { ?><td class="text-right"><?php echo number_format(abs($item['quantity'] * $cprice)); ?></td><?php } ?>
                                </tr>
                                <?php if (!empty($item['description']) && $layout->show('item_note')) { ?>
                                    <tr>
                                        <th colspan="2">--</th>
                                        <td colspan="7" style="text-align: left"><?php echo $item['description']; ?></td>
                                    </tr>
                                <?php } ?>
                            <?php } ?>
                            <?php
                            echo $layout->quantityRow(abs($qty), number_format(abs($aprice)), 9);

                            $rows = [];
                            if ($layout->show('tot_add_discount')) {
                                $rows[] = ['Additional Discount', number_format(abs($order['order']['discount']))];
                            }
                            if ($layout->show('tot_discount')) {
                                $rows[] = ['Total Discount', number_format(abs($order['order']['discount'] + $distTotal))];
                            }
                            echo $layout->totals('', 4, $rows, 9);

                            $rows = [];
                            foreach ($order['order_items'] as $item) {
                                if ($item['product_type'] == 5) {
                                    $rows[] = [$item['full_name'], number_format(abs($item['price']))];
                                }
                            }
                            echo $layout->totals('', 4, $rows, 9);

                            $left = '';
                            if ($layout->show('tot_current')) {
                                $left = '<center><table width="260" class="table" style="border-collapse: collapse;"><tr><td width="130">Current Balance:</td><th style="text-align: right">' . number_format(abs($currentBalance)) . '</th></tr></table></center>';
                            }
                            $rows = $layout->show('tot_net') ? [['Amount After Discount', number_format($net)]] : [];
                            echo $layout->totals($left, 4, $rows, 9, 'style="border: 0" valign="middle"', 'th');

                            $words = $layout->show('tot_words') ? 'Net in words: ' . convertNumberToWord($net) : '';
                            $rows = [];
                            if ($layout->show('tot_paid')) {
                                $rows[] = ['Amount Paid', number_format(abs($order['order']['payment_amount'])), 'th'];
                            }
                            if (!empty($order['order']['payment_amount'])) {
                                if ($layout->show('tot_exchanged')) {
                                    $rows[] = ['Amount Exchanged', number_format(abs($order['order']['payment_with_credit'])), 'th'];
                                }
                                if ($layout->show('tot_balance')) {
                                    $rows[] = ['Balance', number_format(abs($balance))];
                                }
                            }
                            echo $layout->totals($words, 4, $rows, 9, 'class="text-left" style="border: 0" valign="middle"', 'th');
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
<?php if (!$details) { ?>
    <script>
        window.print();
        window.onafterprint = function() {
            window.close();
        }
    </script>
<?php } ?>