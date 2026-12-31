<?php
include_once dirname(__FILE__) . '/../include/settings.php';
global $shop;
$id = !empty($_GET['id']) ? $_GET['id'] : 0;
if (empty($id)) {
    echo "Invalid data";
}
$siteUrl = 'https://azeem.reclinesolutions.com/';
$details = !empty($_GET['detail']) && $_GET['detail'] == 'true' ? true : false;
$largeView = !empty($_GET['largeView']) && $_GET['largeView'] == 'large' ? true : false;
$layout = PrintSettings::load('receiving', $shop['id']);
$customers = new Customers();
$de = new DoubleEntry();
$id = $_GET['id'];

$shopAccounts = new ShopAccounts();
$accountsData = $shopAccounts->getSAs($shop['id']);
$storeAccounts = [];
foreach ($accountsData as $a) {
    $storeAccounts[$a['key_value']] = $a['account_id'];
}

$recevingEntry = $de->getLedgerByTID($id);
$userEntry = [];
$blc = [];

$configs = ['title' => 'Receiving Invoice', 'label' => 'Customer\'s Name', 'sign_label' => 'Customer\'s Sign'];
foreach ($recevingEntry as $row) {
    if ($row['entry_type'] == 'C') {
        if (in_array($row['parent_id'], [$storeAccounts['payable'], $storeAccounts['receivable']])) {
            $userEntry = $row;
            $blc = $de->getOpeningBalance($row['account_id'], 'c');
        }
    } else {
        if (in_array($row['parent_id'], [$storeAccounts['payable'], $storeAccounts['receivable']])) {
            $configs['title'] = 'Payment Invoice';
            $configs['label'] = 'Supplier\'s Name';
            $configs['sign_label'] = 'Supplier\'s Sign';
            $userEntry = $row;
            $userEntry['creditAmount'] = $row['amount'];
            $blc = $de->getOpeningBalance($row['account_id'], 's');
        }
    }
}

// $configs = ['title' => 'Receiving Invoice', 'label' => 'Customer\'s Name', 'sign_label' => 'Customer\'s Sign'];
// foreach ($recevingEntry as $row) {
//     if ($row['entry_type'] == 'C') {
//         $userEntry = $row;
//         $blc = $de->getOpeningBalance($row['account_id'], 'c');
//     } else {
//         if (in_array($row['parent_id'], [$storeAccounts['receivable']])) {
//             $configs['title'] = 'Payment Invoice';
//             // $configs['label'] = 'Supplier\'s Name';
//             // $configs['sign_label'] = 'Supplier\'s Sign';
//             $userEntry = $row;
//             $userEntry['creditAmount'] = $row['amount'];
//             // $blc = $de->getOpeningBalance($row['account_id'], 'c');
//         }
//     }
// }
$gst = 0;
$service_charges = 0;
$price = $userEntry['creditAmount'];
$aprice = 0;
$largeView = true;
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
                            <td>
                                <?php if ($layout->show('title')) { ?><h2 style="margin: 0 0 10px"><?php echo $layout->title($configs['title']); ?></h2><?php } ?>
                                <?php if ($layout->show('ref')) { ?><span style="font-weight: bold; font-size: 14px;">Bill Ref. <?php echo $_GET['id']; ?></span><?php } ?>
                            </td>
                            <td class="text-right" width="250">
                                <?php if ($layout->show('logo')) { ?><img width="120" height="60" style="vertical-align: middle; filter: grayscale(100%);" src="<?php echo $siteUrl; ?>assets/clients/<?php echo $shop['image']; ?>" /><?php } ?>
                            </td>
                        </tr>
                    </table>
                    <table class="table" style="width: 100%; margin: 0" cellspading="0" cellspacing="0">
                        <tr>
                            <?php if ($layout->show('party')) { ?><td width="140" class="text-left"><?php echo $configs['label']; ?>:</td>
                            <th><?php echo $userEntry['title']; ?></th><?php } else { ?><th></th><?php } ?>
                            <?php if ($layout->show('date')) { ?><td width="120" class="text-right">Date Time</td>
                            <td width="160" class="text-right"><?php echo !empty($userEntry['entry_time']) ? dbDateToClient('@' . $userEntry['entry_time']) : ''; ?></td><?php } ?>
                        </tr>
                    </table>
<?php echo $layout->text('header_text'); ?>
                </th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td style="padding: 0;">
                    <table class="recipt-table" width="100%" cellpadding="0" cellspacing="0" cellspading="0" cellspacing="0">
                        <thead>
                            <tr>
                                <?php if ($layout->show('col_sr')) { ?><th width="40" class="text-left thead">Sr.#</th><?php } ?>
                                <th class="text-left thead"<?php echo $layout->itemSpan(); ?>>Description</th>
                                <?php if ($layout->show('col_mode')) { ?><th width="40" class="thead">MODE</th><?php } ?>
                                <?php if ($layout->show('col_total')) { ?><th width="40" class="thead">Amount</th><?php } ?>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <?php if ($layout->show('col_sr')) { ?><td class="text-left"><?php echo 1; ?></td><?php } ?>
                                <td class="text-left" style="padding: 0 6px"<?php echo $layout->itemSpan(); ?>><?php echo $userEntry['v_description']; ?></td>
                                <?php if ($layout->show('col_mode')) { ?><td class="text-left"><?php echo $userEntry['pay_via']; ?></td><?php } ?>
                                <?php if ($layout->show('col_total')) { ?><td class="text-right" style="font-size: 20px;"><?php echo number_format(($userEntry['creditAmount'])); ?></td><?php } ?>
                            </tr>
                            <?php if ($layout->show('tot_words')) { ?><tr class="no-border">
                                <th style="border: 0;" valign="middle" colspan="4" class="text-left">
                                    Net in words: <?php echo convertNumberToWord($userEntry['creditAmount']); ?>
                                </th>
                            </tr><?php } ?>
                            <tr>
                                <th colspan="4" style="border: 0; height: 50px;">
                                    <table class="table" style="border-collapse: collapse; margin: 0 auto;">
                                        <tr>
                                            <?php if (empty($foodpanda['is_default']) && $layout->show('tot_current')) { ?>
                                                <td width="120">Current Balance:</td>
                                                <th width="60" style="text-align: right"><?php echo number_format(($currentBalance), 0); ?></th>
                                            <?php } ?>
                                        </tr>
                                    </table>
                                </th>
                            </tr>
                            <?php if ($layout->show('signs')) { ?><tr>
                                <th colspan="4" style="border: 0">
                                    <table border="0" class="table" width="100%" style="border-collapse: collapse; border: 0">
                                        <tr>
                                            <td width="40%" style="border: 0; text-align: left" align="left">
                                                Owner's Sign

                                            </td>
                                            <td style="border: 0"></td>
                                            <td style="border: 0; text-align: left">
                                                <?php echo $configs['sign_label']; ?>
                                            </td>
                                        </tr>
                                        <tr>
                                            <td style="border: 0">
                                            </td>
                                            <td style="border: 0"></td>
                                            <td style="border: 0; text-align: left">
                                                <strong><?php echo $userEntry['title']; ?></strong>
                                            </td>
                                        </tr>
                                    </table>
                                </th>
                            </tr><?php } ?>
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
            // window.close();
        }
    </script>
<?php } ?>