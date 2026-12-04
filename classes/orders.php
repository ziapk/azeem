<?php

class Orders extends Connection
{

    private $table = 'orders';
    private $table_store = 'store';
    private $table_st = 'store_products';
    private $table_sub = 'order_items';
    private $table_services = 'services';
    private $table_oservice = 'order_services';
    private $table_pro = 'products';
    private $table_rp = 'product_returns';
    private $table_transaction = 'transaction';
    private $table_customers = 'customers';
    private $table_suppliers = 'suppliers';
    private $table_ro = 'return_orders';
    private $table_publisher = 'publishers';

    // public function searchCustomer($shopId, $search)
    // {
    //     $dbh = $this->connectionPool->getConnection();
    //     $stmt = "SELECT * FROM `{$this->table}`  WHERE shopId=:shopId AND (full_name LIKE '" . $search . "%' OR code LIKE '" . $search . "%' OR phoneNumber LIKE '" . $search . "%') LIMIT 10";
    //     $prepare = $dbh->prepare($stmt);
    //     $prepare->bindParam(':shopId', $shopId, PDO::PARAM_STR);
    //     //$prepare->bindParam(':search',$search,PDO::PARAM_STR);
    //     $prepare->execute();
    //     $result = $prepare->fetchAll(PDO::FETCH_ASSOC);
    //     $dbh = $this->connectionPool->releaseConnection($dbh);
    //     return $result;
    // }
    public function getNextId($shopId)
    {
        $dbh = $this->connectionPool->getConnection();
        $stmt = "SELECT last_bill_no from `{$this->table_store}` where id=:shopId";
        $prepare = $dbh->prepare($stmt);
        $prepare->bindParam(':shopId', $shopId, PDO::PARAM_STR);
        $prepare->execute();
        $result = $prepare->fetch(PDO::FETCH_ASSOC);
        $this->connectionPool->releaseConnection($dbh);
        return $result['last_bill_no'] + 1;
    }
    public function setNextId($shopId, $id)
    {
        $dbh = $this->connectionPool->getConnection();
        $stmt = "UPDATE `{$this->table_store}` SET last_bill_no = :last_bill_no where id=:shopId";
        $prepare = $dbh->prepare($stmt);
        $prepare->bindParam(':shopId', $shopId, PDO::PARAM_STR);
        $prepare->bindParam(':last_bill_no', $id, PDO::PARAM_STR);
        $prepare->execute();
        $this->connectionPool->releaseConnection($dbh);
    }

    public function updateOrderAdjustment($array)
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $stmt = "UPDATE `{$this->table}` SET `paid_amount`=paid_amount+:amount, status=:status WHERE id=:id";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':amount', $array['amount'], PDO::PARAM_STR);
            $prepare->bindParam(':status', $array['status'], PDO::PARAM_STR);
            $prepare->bindParam(':id', $array['id'], PDO::PARAM_STR);
            $prepare->execute();
            $result = $prepare->rowCount();
            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    private function aggregateInventoryEntries(array $entries): array
    {
        $map = [];
        foreach ($entries as $entry) {
            $key = $entry['product_id'] . '|' . $entry['shop_id'] . '|' . $entry['movement_type'];
            $map[$key] = ($map[$key] ?? 0) + $entry['quantity'];
        }
        return $map;
    }

    private function getInventoryReverseMovements(array $oldMap, array $newMap, Inventory $inventory): array
    {
        $reverse = [];
        foreach ($oldMap as $key => $oldQty) {
            $newQty = $newMap[$key] ?? 0;
            if ($oldQty > $newQty) {
                list($product_id, $shop_id, $movement_type) = explode('|', $key);
                $reverse[] = [
                    'product_id' => (int)$product_id,
                    'shop_id' => (int)$shop_id,
                    'movement_type' => $inventory->invertMovementType($movement_type),
                    'quantity' => $oldQty - $newQty,
                ];
            }
        }
        return $reverse;
    }


    public function prepareOrder($array)
    {
        // @array is payload
        // @Customer is class object
        // @Store is class object
        // @ShopAccounts is class object
        // @DoubleEntry is class object
        // @UserInfo is session information

        $customersObj = new Customers();
        $customer = $customersObj->getCustomer($array['customerId']);

        if (!empty($customer)) {

            $storeObj = new Store();
            $shopAccounts = new ShopAccounts();
            $doubleEntry = new DoubleEntry();
            $userObj = UserInfo();
            $user = $userObj['user'];
            $shop = $userObj['shop'];

            $status = 9;
            $totalDiscount = 0;
            $additionalDiscount = 0;
            $parked = false;

            $storeDATA = $storeObj->getStore($shop['id']);

            // always computed: the ledger reads these below even on 0-payment
            // (credit / fully discounted) orders.
            //
            // TAX BASE: GST and service charges are levied on the DISCOUNTED value
            // (subTotal - bill discount) — the same base the POS screen quotes and
            // the cashier actually collects. Charging them on the gross subTotal
            // instead over-billed every discounted sale by the tax on the discount,
            // so the bill could never satisfy the paid-in-full test below (it stuck
            // on status 8 "Partial Paid"), the customer's ledger kept a phantom
            // receivable, and the printed invoice showed an amount still due.
            // print/index.php and api/getSaleReport.php must use this same base.
            $billDiscount = !empty($array['discount']) ? (float)$array['discount'] : 0;
            $totals = billTotals(
                $array['subTotal'],
                $billDiscount,
                !empty($array['gst']) ? $array['gst'] : 0,
                !empty($array['service_charges']) ? $array['service_charges'] : 0
            );
            $taxableValue = $totals['taxable'];
            $gst = $totals['gst'];
            $service_charges = $totals['service_charges'];

            if ($array['status'] == 1) {
                $status = 1; // parked
                $parked = true;
            } else if (!empty($array['payment_amount'])) {
                $status = 8;
                if (($totals['net'] - $array['payment_amount']) == 0) {
                    $status = 2;
                }
            }

            $data = [
                'user_id' => $user['id'],
                'customer_name' => $array['customer_name'],
                'customer_id' => !empty($customer['id']) ? $customer['id'] : 0,
                'status' => $status,
                'price' => $array['subTotal'],
                'paid_amount' => $array['payment_amount'],
                'show_discount' => !empty($array['show_discount']) ? 1 : 0,
                'discount' => $array['discount'],
                'show_bundle' => !empty($array['show_bundle']) ? 1 : 0,
                'gst' => $array['gst'],
                'service_charges' => !empty($array['service_charges']) ? $array['service_charges'] : 0,
                'shopId' => !empty($array['shopId']) ? $array['shopId'] : $shop['id'],
                'order_date' => $storeDATA['sale_date'],
                'summery' => $array['summery'],
                'ref_no' => $array['ref_no'],
                'id' => $array['id'],
                'linked_shop' => $customer['linked_shop'],
                'status_id' => !empty($array['status_id']) ? $array['status_id'] : null,
                'expected_delivery_date' => !empty($array['expected_delivery_date']) ? $array['expected_delivery_date'] : null,
            ];

            $additionalDiscount += $array['discount'];
            $accountsData = $shopAccounts->getSAs($shop['id']);
            $storeAccounts = [];
            foreach ($accountsData as $a) {
                $storeAccounts[$a['key_value']] = $a['account_id'];
            }

            $oldOrderMainQty = [];
            $oldRawQty = [];
            if (!empty($array['id'])) { // rollback inventory and transaction data of an existing order

                $orderDetail = $this->getOrder($array['id']); // get full order details
                $currentStatus = $orderDetail['order']['status']; // get current status
                $inventory = new Inventory();
                $orderShopId = (int)$orderDetail['order']['shopId'];
                $linkedShopId = !empty($orderDetail['customer']['linked_shop']) ? (int)$orderDetail['customer']['linked_shop'] : null;
                $isBecomingParked = $status == 1;

                // A parked bill is only dated when it is actually cleared: move it to
                // the current sale date so the bill and its ledger land on that day.
                if ($currentStatus == 1 && !$isBecomingParked) {
                    $data['reset_order_date'] = true;
                }

                // Only carry forward old quantities when the order was already active (had inventory logged).
                // Parked orders (status=1) have no ledger entries, so all items must be treated as new.
                if (in_array($currentStatus, [2, 8, 9])) {
                    foreach ($orderDetail['order_items'] as $item) {
                        $qty = (float)$item['quantity'];
                        if ($qty <= 0) {
                            continue;
                        }
                        $oldOrderMainQty[$item['product_id']] = ($oldOrderMainQty[$item['product_id']] ?? 0) + $qty;
                        if (!empty($item['raw_items'])) {
                            foreach ($item['raw_items'] as $raw) {
                                $rawProductId = !empty($raw['product']['id']) ? $raw['product']['id'] : null;
                                if (!$rawProductId) {
                                    continue;
                                }
                                $oldRawQty[$rawProductId] = ($oldRawQty[$rawProductId] ?? 0) + (float)$raw['quantity'];
                            }
                        }
                    }
                }

                if (in_array($currentStatus, [2, 8, 9])) { // if current status is completed or partial paid or draft

                    if ($isBecomingParked) {
                        // ── INVENTORY: reverse entire order when moving to park/draft — no new inventory should remain.
                        $inventory->reverseByRef(
                            Inventory::REF_ORDER,
                            (int)$orderDetail['order']['id'],
                            (int)($user['role'] == 'owner' ? $user['id'] : $user['created_by']),
                            'Rollback before re-processing order #' . $orderDetail['order']['id']
                        );
                    } else {
                        $oldEntries = [];
                        foreach ($orderDetail['order_items'] as $item) {
                            $qty = (float)$item['quantity'];
                            if ($qty <= 0) {
                                continue;
                            }
                            $oldEntries[] = [
                                'product_id' => $item['product_id'],
                                'shop_id' => $orderShopId,
                                'movement_type' => Inventory::SALE,
                                'quantity' => $qty,
                            ];
                            if (!empty($linkedShopId)) {
                                $oldEntries[] = [
                                    'product_id' => $item['product_id'],
                                    'shop_id' => $linkedShopId,
                                    'movement_type' => Inventory::SUPPLY,
                                    'quantity' => $qty,
                                ];
                            }
                            if (!empty($item['raw_items'])) {
                                foreach ($item['raw_items'] as $raw) {
                                    $rawProductId = !empty($raw['product']['id']) ? $raw['product']['id'] : null;
                                    $rawQty = (float)$raw['quantity'];
                                    if (!$rawProductId || $rawQty <= 0) {
                                        continue;
                                    }
                                    $oldEntries[] = [
                                        'product_id' => $rawProductId,
                                        'shop_id' => $orderShopId,
                                        'movement_type' => Inventory::SALE,
                                        'quantity' => $rawQty,
                                    ];
                                }
                            }
                        }

                        $newEntries = [];
                        foreach ($array['items'] as $item) {
                            $qty = (float)$item['qty'] + (!empty($item['unpack_qty']) ? (float)$item['unpack_qty'] : 0);
                            if ($qty > 0) {
                                $newEntries[] = [
                                    'product_id' => (int)$item['id'],
                                    'shop_id' => $orderShopId,
                                    'movement_type' => Inventory::SALE,
                                    'quantity' => $qty,
                                ];
                                if (!empty($linkedShopId)) {
                                    $newEntries[] = [
                                        'product_id' => (int)$item['id'],
                                        'shop_id' => $linkedShopId,
                                        'movement_type' => Inventory::SUPPLY,
                                        'quantity' => $qty,
                                    ];
                                }
                            }
                            if (!empty($item['raw_items'])) {
                                foreach ($item['raw_items'] as $raw) {
                                    $rawProductId = !empty($raw['product']['id']) ? $raw['product']['id'] : null;
                                    $rawQty = (float)($raw['qty'] ?? 0);
                                    if (!$rawProductId || $rawQty <= 0) {
                                        continue;
                                    }
                                    $newEntries[] = [
                                        'product_id' => $rawProductId,
                                        'shop_id' => $orderShopId,
                                        'movement_type' => Inventory::SALE,
                                        'quantity' => $rawQty,
                                    ];
                                }
                            }
                        }

                        $oldMap = $this->aggregateInventoryEntries($oldEntries);
                        $newMap = $this->aggregateInventoryEntries($newEntries);
                        $reverseMovements = $this->getInventoryReverseMovements($oldMap, $newMap, $inventory);
                        foreach ($reverseMovements as $movement) {
                            $inventory->logMovement([
                                'product_id' => $movement['product_id'],
                                'shop_id' => $movement['shop_id'],
                                'owner_id' => (int)($user['role'] == 'owner' ? $user['id'] : $user['created_by']),
                                'movement_type' => $movement['movement_type'],
                                'quantity' => (float)$movement['quantity'],
                                'ref_type' => Inventory::REF_ORDER,
                                'ref_id' => (int)$orderDetail['order']['id'],
                                'note' => 'Partial rollback before re-processing order #' . $orderDetail['order']['id'],
                                'created_by' => (int)($user['role'] == 'owner' ? $user['id'] : $user['created_by']),
                            ]);
                        }
                    }

                    // Only retire the ledger when the order is leaving the books.
                    // A parked order has no ledger, so its transactions must go. For a
                    // normal edit we deliberately leave them standing: the posting block
                    // below UPDATES those same transaction rows from the new payload,
                    // which keeps each bill's id — and so its place in the ledger, which
                    // is ordered by transaction id — exactly where it was.
                    if ($isBecomingParked) {
                        $doubleEntry->deleteTransactionByOrderId($orderDetail['order']['id']);
                    }
                }
            }
            $order_id = $this->createOrder($data);

            if ($status == 1 && !empty($array['id'])) { // when edit a parked entry
                $order_id = $array['id'];
            }

            if ($order_id) {
                $items = [];
                if (sizeof($array['items'])) {
                    $this->deleteOrderItems($order_id);
                    $this->deleteOrderServices($order_id);

                    $remainingOldMainQty = $oldOrderMainQty;
                    $remainingOldRawQty = $oldRawQty;
                    $c = [];
                    foreach ($array['items'] as $item) {
                        $discount = !empty($item['discount']) ? $item['discount'] : 0;
                        $qty = (float)$item['qty'] + (!empty($item['unpack_qty']) ? (float)$item['unpack_qty'] : 0);
                        $inventoryQuantity = 0;
                        if ($qty > 0 && !empty($remainingOldMainQty[$item['id']])) {
                            if ($qty > $remainingOldMainQty[$item['id']]) {
                                $inventoryQuantity = $qty - $remainingOldMainQty[$item['id']];
                                $remainingOldMainQty[$item['id']] = 0;
                            } else {
                                $remainingOldMainQty[$item['id']] -= $qty;
                                $inventoryQuantity = 0;
                            }
                        } elseif ($qty > 0) {
                            $inventoryQuantity = $qty;
                        }

                        $rawItems = [];
                        foreach ($item['raw_items'] as $value) {
                            $rawQty = (float)($value['qty'] ?? 0);
                            $rawProductId = !empty($value['product']['id']) ? $value['product']['id'] : null;
                            $rawInventoryQuantity = 0;
                            if ($rawQty > 0 && $rawProductId !== null && !empty($remainingOldRawQty[$rawProductId])) {
                                if ($rawQty > $remainingOldRawQty[$rawProductId]) {
                                    $rawInventoryQuantity = $rawQty - $remainingOldRawQty[$rawProductId];
                                    $remainingOldRawQty[$rawProductId] = 0;
                                } else {
                                    $remainingOldRawQty[$rawProductId] -= $rawQty;
                                    $rawInventoryQuantity = 0;
                                }
                            } elseif ($rawQty > 0) {
                                $rawInventoryQuantity = $rawQty;
                            }
                            $value['inventory_quantity'] = $rawInventoryQuantity;
                            $rawItems[] = $value;
                        }

                        $d = [
                            'shopId' => $shop['id'],
                            'owner_id' => $user['role'] == 'owner' ? $user['id'] : $user['created_by'],
                            'product_id' => $item['id'],
                            'order_id' => $order_id,
                            'description' => isset($item['description']) ? $item['description'] : '',
                            'quantity' => $qty,
                            'pack_size' => !empty($item['pack_size']) ? $item['pack_size'] : 0,
                            'pack_qty' => !empty($item['pack_qty']) ? $item['pack_qty'] : 0,
                            'unpack_qty' => !empty($item['unpack_qty']) ? $item['unpack_qty'] : 0,
                            'discount' => $discount,
                            'discount_type' => !empty($item['discount_type']) ? $item['discount_type'] : 1,
                            'price' => isset($item['price']) ? $item['price'] : 0,
                            'services' => $item['services'],
                            'raw_items' => $rawItems,
                            'status' => $array['status'],
                            'item_status' => !empty($item['item_status']) ? $item['item_status'] : 1,
                            'employee_id' => !empty($item['employee_id']) ? $item['employee_id'] : null,
                            'start_date' => !empty($item['start_date']) ? $item['start_date'] : null,
                            'end_date' => !empty($item['end_date']) ? $item['end_date'] : null,
                            'priority' => !empty($item['priority']) ? $item['priority'] : 1,
                            'inventory_quantity' => $inventoryQuantity,
                        ];

                        // discount coming from the cart is PER UNIT, while `subTotal`
                        // is already net of discount AND multiplied by qty — so the
                        // ledger gross must use the discount times the quantity too.
                        $totalDiscount += (float)$discount * $qty;
                        $c[] = $this->createOrderDetails($d, $customer);
                    }
                }

                if ($status != 1) { // if not in park state


                    $orderDetail = $this->getOrder($order_id);
                    $assetPrice = $data['price'] + $totalDiscount;
                    $cash = $data['paid_amount'];
                    $saleDiscount = $totalDiscount + $additionalDiscount;
                    $receivable = ($assetPrice - $saleDiscount) + $gst + $service_charges;
                    $defaultId = 0;
                    
                    // Ledger entries always sit on the bill's own date, so editing an
                    // old bill never splits it between sale reports and the ledger.
                    $saleDate = $orderDetail['order']['order_date'];

                    foreach ($array['payment_with'] as $value) {
                        if (!empty($value['is_default'])) {
                            $defaultId = $value['id'];
                        }
                    }

                    $makeTransaction = [
                        'description' => !empty($array['summery']) ? $array['summery'] : "ORDER ID: " . $orderDetail['order']['order_custom_id'] . " PLACED",
                        'transaction_date' => $saleDate,
                        'reference' => !empty($array['ref_no']) ? $array['ref_no'] : '',
                        'transaction_type' => 'SALE',
                        'shopId' => $shop['id'],
                        'created_by' => $_SESSION['user_credentials']['id'],
                        'order_ref' => $order_id,
                        'supply_ref' => null,
                    ];

                    // Update the transactions this order already owns from the new
                    // payload rather than minting new ids on every save.
                    $existingTransactionIds = $doubleEntry->getReusableTransactionIdsByOrderId($order_id);
                    $transactionSlot = 0;

                    $makeTransactionId = $doubleEntry->upsertTransaction(
                        isset($existingTransactionIds[$transactionSlot]) ? $existingTransactionIds[$transactionSlot] : null,
                        $makeTransaction
                    );
                    $transactionSlot++;

                    // assets debit entry - credit
                    // assets receivable entry - debit
                    // expense discount entry - debit

                    // receivable credit entry
                    $entry = [
                        'transaction_id' => $makeTransactionId,
                        'account_id' => $customer['account_id'],
                        'entry_type' => 'D',
                        'description' => '',
                        'amount' => $receivable,
                        'payment_mode' => $defaultId,
                        'user_id' => $_SESSION['user_credentials']['id'],
                    ];
                    $a[] = $doubleEntry->makeEntry($entry);

                    if (!empty($saleDiscount)) {
                        // saleDiscount credit entry
                        $entry = [
                            'transaction_id' => $makeTransactionId,
                            'account_id' => $storeAccounts['sale_discount'],
                            'entry_type' => 'D',
                            'description' => '',
                            'amount' => $saleDiscount, // 200 @ 10%
                            'payment_mode' => $defaultId,
                            'user_id' => $_SESSION['user_credentials']['id'],
                        ];
                        $a[] = $doubleEntry->makeEntry($entry);
                    }

                    if (!empty($gst) && !empty($storeAccounts['gst'])) {
                        // saleDiscount credit entry
                        $entry = [
                            'transaction_id' => $makeTransactionId,
                            'account_id' => $storeAccounts['gst'],
                            'entry_type' => 'C',
                            'description' => '',
                            'amount' => $gst, // 200 @ 10%
                            'payment_mode' => $defaultId,
                            'user_id' => $_SESSION['user_credentials']['id'],
                        ];
                        $a[] = $doubleEntry->makeEntry($entry);
                    } else {
                        $assetPrice += $gst;
                    }

                    if (!empty($service_charges) && $storeAccounts['service_charges']) {
                        // saleDiscount credit entry
                        $entry = [
                            'transaction_id' => $makeTransactionId,
                            'account_id' => $storeAccounts['service_charges'],
                            'entry_type' => 'C',
                            'description' => '',
                            'amount' => $service_charges, // 200 @ 10%
                            'payment_mode' => $defaultId,
                            'user_id' => $_SESSION['user_credentials']['id'],
                        ];
                        $a[] = $doubleEntry->makeEntry($entry);
                    } else {
                        $assetPrice += $service_charges;
                    }

                    $entry = [
                        'transaction_id' => $makeTransactionId,
                        'account_id' => $storeAccounts['assets'],
                        'entry_type' => 'C',
                        'description' => '',
                        'amount' => $assetPrice, // 2000
                        'payment_mode' => $defaultId,
                        'user_id' => $_SESSION['user_credentials']['id'],
                    ];

                    $a[] = $doubleEntry->makeEntry($entry);

                    if (!empty($cash)) {
                        $makeTransactionId = $doubleEntry->upsertTransaction(
                            isset($existingTransactionIds[$transactionSlot]) ? $existingTransactionIds[$transactionSlot] : null,
                            $makeTransaction
                        );
                        $transactionSlot++;
                        foreach ($array['payment_with'] as $value) {
                            if (!empty($value['amount'])) {
                                // cash credit entry
                                $entry = [
                                    'transaction_id' => $makeTransactionId,
                                    'account_id' => $storeAccounts['cash'],
                                    'entry_type' => 'D',
                                    'description' => '',
                                    'amount' => $value['amount'], // 200 @ 10%
                                    'payment_mode' => $value['id'],
                                    'user_id' => $_SESSION['user_credentials']['id'],
                                ];
                                $a[] = $doubleEntry->makeEntry($entry);

                                // receivable credit entry
                                $entry = [
                                    'transaction_id' => $makeTransactionId,
                                    'account_id' => $customer['account_id'],
                                    'entry_type' => 'C',
                                    'description' => '',
                                    'amount' => $value['amount'],
                                    'payment_mode' => $value['id'],
                                    'user_id' => $_SESSION['user_credentials']['id'],
                                ];
                                $a[] = $doubleEntry->makeEntry($entry);
                            }
                        }
                    }

                    // Retire any transaction this order used to own but no longer needs —
                    // a bill that was part-paid and is now pure credit posts one
                    // transaction where it previously posted two, and the leftover would
                    // otherwise keep its payment entries live and show the bill as paid.
                    for ($i = $transactionSlot; $i < count($existingTransactionIds); $i++) {
                        $doubleEntry->retireTransaction($existingTransactionIds[$i]);
                    }

                    $newsletter = new Newsletter();
                    $send = $newsletter->send([
                        'subject' => "Order.#" . $orderDetail['order']['order_custom_id'] . " has been generated",
                        'body' => $newsletter->drawInvoice($order_id),
                        'sentTo' => [['email' => !empty($customer['email']) ? $customer['email'] : 'zia.pccr@yahoo.com', 'name' => $array['customer_name']]],
                        'ccEmails' => [['email' => $shop['company_email'], 'name' => $shop['full_name']]],
                        'client' => $shop['full_name'],
                        'labels' => [$makeTransaction['transaction_type']]
                    ]);
                }

                return ['status' => 200, 'send' => $send, 'message' => 'successfully done', 'order' => ['id' => $order_id]];
            }
        } else {
            return ['status' => 400, 'message' => 'Please select a customer'];
        }
    }
    public function createOrder($array)
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            if (!empty($array['id'])) {
                $resetOrderDate = !empty($array['reset_order_date']);
                $stmt = "UPDATE `{$this->table}` SET `user_id`=:user_id, `customer_id`=:customer_id, `customer_name`=:customer_name, `status`=:status, `price`=:price, `paid_amount`=:paid_amount, `discount`=:discount, `shopId`=:shopId, `linked_shop`=:linked_shop, `gst`=:gst, `service_charges`=:service_charges, `summery`=:summery, `ref_no`=:ref_no, `show_discount`=:show_discount, `show_bundle`=:show_bundle, status_id=:status_id, expected_delivery_date=:expected_delivery_date" . ($resetOrderDate ? ", `order_date`=:order_date" : "") . " WHERE id=:id";
                $prepare = $dbh->prepare($stmt);
                if ($resetOrderDate) {
                    $prepare->bindParam(':order_date', $array['order_date'], PDO::PARAM_STR);
                }
                $prepare->bindParam(':user_id', $array['user_id'], PDO::PARAM_STR);
                $prepare->bindParam(':customer_id', $array['customer_id'], PDO::PARAM_STR);
                $prepare->bindParam(':customer_name', $array['customer_name'], PDO::PARAM_STR);
                $prepare->bindParam(':status', $array['status'], PDO::PARAM_STR);
                $prepare->bindParam(':price', $array['price'], PDO::PARAM_STR);
                $prepare->bindParam(':paid_amount', $array['paid_amount'], PDO::PARAM_STR);
                $prepare->bindParam(':discount', $array['discount'], PDO::PARAM_STR);
                $prepare->bindParam(':shopId', $array['shopId'], PDO::PARAM_STR);
                $prepare->bindParam(':linked_shop', $array['linked_shop'], PDO::PARAM_STR);
                // $prepare->bindParam(':order_date', $array['order_date'], PDO::PARAM_STR);
                $prepare->bindParam(':gst', $array['gst'], PDO::PARAM_STR);
                $prepare->bindParam(':service_charges', $array['service_charges'], PDO::PARAM_STR);
                $prepare->bindParam(':summery', $array['summery'], PDO::PARAM_STR);
                $prepare->bindParam(':ref_no', $array['ref_no'], PDO::PARAM_STR);
                $prepare->bindParam(':show_discount', $array['show_discount'], PDO::PARAM_STR);
                $prepare->bindParam(':show_bundle', $array['show_bundle'], PDO::PARAM_STR);
                $prepare->bindParam(':id', $array['id'], PDO::PARAM_STR);
                $prepare->bindParam(':status_id', $array['status_id'], PDO::PARAM_STR);
                $prepare->bindParam(':expected_delivery_date', $array['expected_delivery_date'], PDO::PARAM_STR);
                $prepare->execute();
                $result = $prepare->rowCount();
                return $array['id'];
            } else {
                $id = $this->getNextId($array['shopId']);
                $stmt = "INSERT INTO `{$this->table}` (`order_custom_id`,`user_id`, `customer_id`, `customer_name`, `status`, `price`, `paid_amount`, `discount`, `shopId`, `linked_shop`, `order_date`, `gst`, `service_charges`, `summery`, `ref_no`, `show_discount`, `show_bundle`, `status_id`, `expected_delivery_date`) VALUES (:order_custom_id, :user_id, :customer_id, :customer_name, :status, :price, :paid_amount, :discount, :shopId, :linked_shop, :order_date, :gst, :service_charges, :summery, :ref_no, :show_discount, :show_bundle, :status_id, :expected_delivery_date)";
                $prepare = $dbh->prepare($stmt);
                $prepare->bindParam(':order_custom_id', $id, PDO::PARAM_STR);
                $prepare->bindParam(':user_id', $array['user_id'], PDO::PARAM_STR);
                $prepare->bindParam(':customer_id', $array['customer_id'], PDO::PARAM_STR);
                $prepare->bindParam(':customer_name', $array['customer_name'], PDO::PARAM_STR);
                $prepare->bindParam(':status', $array['status'], PDO::PARAM_STR);
                $prepare->bindParam(':price', $array['price'], PDO::PARAM_STR);
                $prepare->bindParam(':paid_amount', $array['paid_amount'], PDO::PARAM_STR);
                $prepare->bindParam(':discount', $array['discount'], PDO::PARAM_STR);
                $prepare->bindParam(':shopId', $array['shopId'], PDO::PARAM_STR);
                $prepare->bindParam(':linked_shop', $array['linked_shop'], PDO::PARAM_STR);
                $prepare->bindParam(':order_date', $array['order_date'], PDO::PARAM_STR);
                $prepare->bindParam(':gst', $array['gst'], PDO::PARAM_STR);
                $prepare->bindParam(':service_charges', $array['service_charges'], PDO::PARAM_STR);
                $prepare->bindParam(':summery', $array['summery'], PDO::PARAM_STR);
                $prepare->bindParam(':ref_no', $array['ref_no'], PDO::PARAM_STR);
                $prepare->bindParam(':show_discount', $array['show_discount'], PDO::PARAM_STR);
                $prepare->bindParam(':show_bundle', $array['show_bundle'], PDO::PARAM_STR);
                $prepare->bindParam(':status_id', $array['status_id'], PDO::PARAM_STR);
                $prepare->bindParam(':expected_delivery_date', $array['expected_delivery_date'], PDO::PARAM_STR);
                $prepare->execute();
                $result = $dbh->lastInsertId();
                if (!empty($result)) {
                    $this->setNextId($array['shopId'], $id);
                }
                return $result;
            }
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    public function orderReturnAll($array, $reverse = false, $ownerShopId, $flag = 1)
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $stmt = "INSERT INTO `{$this->table_rp}` (`user_id`, `shopId`, `order_id`, `product_id`, `quantity`, `price`, `discount`, `discount_type`, `discount_value`, `type`, `pack_size`, `pack_qty`, `unpack_qty` ) VALUES (:user_id, :shopId, :order_id, :product_id, :quantity, :price, :discount, :discount_type, :discount_value, :type, :pack_size, :pack_qty, :unpack_qty)";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':user_id', $array['user_id'], PDO::PARAM_STR);
            $prepare->bindParam(':shopId', $array['shopId'], PDO::PARAM_STR);
            $prepare->bindParam(':order_id', $array['order_id'], PDO::PARAM_STR);
            $prepare->bindParam(':product_id', $array['product_id'], PDO::PARAM_STR);
            $prepare->bindParam(':quantity', $array['quantity'], PDO::PARAM_STR);
            $prepare->bindParam(':price', $array['price'], PDO::PARAM_STR);
            $prepare->bindParam(':discount', $array['discount'], PDO::PARAM_STR);
            $prepare->bindParam(':discount_type', $array['discount_type'], PDO::PARAM_STR);
            $prepare->bindParam(':discount_value', $array['discount_value'], PDO::PARAM_STR);
            $prepare->bindParam(':type', $array['type'], PDO::PARAM_STR);
            $prepare->bindParam(':pack_size', $array['pack_size'], PDO::PARAM_STR);
            $prepare->bindParam(':pack_qty', $array['pack_qty'], PDO::PARAM_STR);
            $prepare->bindParam(':unpack_qty', $array['unpack_qty'], PDO::PARAM_STR);
            $prepare->execute();
            $result = $dbh->lastInsertId();
            if ($flag == 2) {
                // ── INVENTORY: customer return flow ──
                $inventory = new Inventory();
                // inventory_quantity is the delta vs. what was already posted on a previous
                // approved save; 0 means "already in the ledger" and must NOT fall back to full qty.
                $quantity = isset($array['inventory_quantity']) ? (float)$array['inventory_quantity'] : (float)$array['quantity'];
                if ($quantity > 0) {
                    if ($reverse) {
                        // Reversing a previously processed return — stock goes back OUT
                        $inventory->logMovement([
                            'product_id'    => (int)$array['product_id'],
                            'shop_id'       => (int)$array['shopId'],
                            'owner_id'      => (int)$array['owner_id'],
                            'movement_type' => Inventory::SALE,
                            'quantity'      => $quantity,
                            'ref_type'      => Inventory::REF_RETURN_ORDER,
                            'ref_id'        => (int)$array['order_id'],
                            'note'          => 'Return reversal — stock sent back out',
                            'created_by'    => (int)$array['user_id'],
                        ]);
                    } else {
                        if (!empty($ownerShopId)) {
                            // Return goes to owner's shop (stock IN there)
                            $inventory->logMovement([
                                'product_id'    => (int)$array['product_id'],
                                'shop_id'       => (int)$ownerShopId,
                                'owner_id'      => (int)$array['owner_id'],
                                'movement_type' => Inventory::RETURN_IN,
                                'quantity'      => $quantity,
                                'ref_type'      => Inventory::REF_RETURN_ORDER,
                                'ref_id'        => (int)$array['order_id'],
                                'note'          => 'Customer return received at owner shop',
                                'created_by'    => (int)$array['user_id'],
                            ]);
                            // And comes out of the original shop
                            $inventory->logMovement([
                                'product_id'    => (int)$array['product_id'],
                                'shop_id'       => (int)$array['shopId'],
                                'owner_id'      => (int)$array['owner_id'],
                                'movement_type' => Inventory::SALE,
                                'quantity'      => $quantity,
                                'ref_type'      => Inventory::REF_RETURN_ORDER,
                                'ref_id'        => (int)$array['order_id'],
                                'note'          => 'Transfer out for customer return to owner shop',
                                'created_by'    => (int)$array['user_id'],
                            ]);
                        } else {
                            // Simple customer return — stock comes back IN to this shop
                            $inventory->logMovement([
                                'product_id'    => (int)$array['product_id'],
                                'shop_id'       => (int)$array['shopId'],
                                'owner_id'      => (int)$array['owner_id'],
                                'movement_type' => Inventory::RETURN_IN,
                                'quantity'      => $quantity,
                                'ref_type'      => Inventory::REF_RETURN_ORDER,
                                'ref_id'        => (int)$array['order_id'],
                                'note'          => 'Customer return received',
                                'created_by'    => (int)$array['user_id'],
                            ]);
                        }
                    }
                }
            }
            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    public function addColumn($columnName, $after, $table)
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $stmt = "ALTER TABLE `{$table}` ADD COLUMN IF NOT EXISTS `{$columnName}` int(11) NULL DEFAULT NULL AFTER `{$after}`";
            $prepare = $dbh->prepare($stmt);
            $prepare->execute();
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    public function deleteOrderItem($order_id, $product_id)
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $stmt = "DELETE FROM `{$this->table_sub}` where `order_id` = :order_id and `product_id` = :product_id";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':order_id', $order_id, PDO::PARAM_STR);
            $prepare->bindParam(':product_id', $product_id, PDO::PARAM_STR);
            $prepare->execute();
            $result = $prepare->rowCount();
            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    public function deleteReturnOrderItem($id)
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $stmt = "DELETE FROM `{$this->table_rp}` where `order_id` = :order_id";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':order_id', $id, PDO::PARAM_STR);
            $prepare->execute();
            $result = $prepare->rowCount();
            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    public function updateOrderItem($order_id, $product_id, $qty)
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $stmt = "UPDATE `{$this->table_sub}` SET quantity=quantity-:qty where `order_id` = :order_id and `product_id` = :product_id";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':product_id', $product_id, PDO::PARAM_STR);
            $prepare->bindParam(':qty', $qty, PDO::PARAM_STR);
            $prepare->bindParam(':order_id', $order_id, PDO::PARAM_STR);
            $prepare->execute();
            $result = $prepare->rowCount();
            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    public function deleteOrderItems($order_id)
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $stmt = "DELETE FROM `{$this->table_sub}` where `order_id` = :order_id";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':order_id', $order_id, PDO::PARAM_STR);
            $prepare->execute();
            $result = $prepare->rowCount();
            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }
    public function deleteOrderServices($order_id)
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $stmt = "DELETE FROM `{$this->table_oservice}` where `order_id` = :order_id";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':order_id', $order_id, PDO::PARAM_STR);
            $prepare->execute();
            $result = $prepare->rowCount();
            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    public function getOrderItemsByProductIds($productIds, $customer_id)
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $stmt = "SELECT i.* FROM `{$this->table_sub}` as i left join `{$this->table}` as o on o.id=i.order_id where o.status IN (2, 5, 6, 7, 8, 9) and o.customer_id = :customer_id and i.product_id IN (" . implode(', ', $productIds) . ")";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':customer_id', $customer_id, PDO::PARAM_STR);
            $prepare->execute();
            $result = $prepare->fetchAll(PDO::FETCH_ASSOC);
            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }
    public function createOrderService($array)
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $stmt = "INSERT INTO `{$this->table_oservice}` (`order_id`, `order_item_id`, `service_id`, `status_id`, `employee_id`, `cost`, `price`, `flag`) VALUES (:order_id,:order_item_id,:service_id,:status_id,:employee_id,:cost,:price,:flag)";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':order_id', $array['order_id'], PDO::PARAM_STR);
            $prepare->bindParam(':order_item_id', $array['order_item_id'], PDO::PARAM_STR);
            $prepare->bindParam(':service_id', $array['service_id'], PDO::PARAM_STR);
            $prepare->bindParam(':status_id', $array['status_id'], PDO::PARAM_STR);
            $prepare->bindParam(':employee_id', $array['employee_id'], PDO::PARAM_STR);
            $prepare->bindParam(':cost', $array['cost'], PDO::PARAM_STR);
            $prepare->bindParam(':price', $array['price'], PDO::PARAM_STR);
            $prepare->bindParam(':flag', $array['flag'], PDO::PARAM_STR);
            $prepare->execute();
            $result = $dbh->lastInsertId();
            if ($array['flag'] == 2) {
                $inventoryQty = isset($array['inventory_quantity']) ? (float)$array['inventory_quantity'] : (float)($array['quantity'] ?? 1);
                if ($inventoryQty > 0) {
                    // ── INVENTORY: raw material consumed as part of service/order ──
                    $inventory = new Inventory();
                    $inventory->logMovement([
                        'product_id'    => (int)$array['service_id'],
                        'shop_id'       => (int)$array['shopId'],
                        'owner_id'      => (int)$array['owner_id'],
                        'movement_type' => Inventory::SALE,
                        'quantity'      => $inventoryQty,
                        'ref_type'      => Inventory::REF_ORDER,
                        'ref_id'        => (int)$array['order_id'],
                        'note'          => 'Raw material consumed in order service',
                        'created_by'    => (int)$array['owner_id'],
                    ]);
                }
            }
            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    public function createOrderDetails($array, $customer = null)
    {
        $dbh = $this->connectionPool->getConnection();
        try {

            $stmt = "INSERT INTO `{$this->table_sub}` (`order_id`, `product_id`, `quantity`, `price`, `discount`, `discount_type`, `description`, `item_status`, `employee_id`, `start_date`, `end_date`, `priority`, `pack_size`, `pack_qty`, `unpack_qty`) VALUES (:order_id, :product_id, :quantity, :price, :discount, :discount_type, :description, :item_status,:employee_id,:start_date,:end_date, :priority, :pack_size, :pack_qty, :unpack_qty)";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':order_id', $array['order_id'], PDO::PARAM_STR);
            $prepare->bindParam(':product_id', $array['product_id'], PDO::PARAM_STR);
            $prepare->bindParam(':quantity', $array['quantity'], PDO::PARAM_STR);
            $prepare->bindParam(':description', $array['description'], PDO::PARAM_STR);
            $prepare->bindParam(':price', $array['price'], PDO::PARAM_STR);
            $prepare->bindParam(':discount', $array['discount'], PDO::PARAM_STR);
            $prepare->bindParam(':discount_type', $array['discount_type'], PDO::PARAM_STR);
            $prepare->bindParam(':item_status', $array['item_status'], PDO::PARAM_STR);
            $prepare->bindParam(':employee_id', $array['employee_id'], PDO::PARAM_STR);
            $prepare->bindParam(':start_date', $array['start_date'], PDO::PARAM_STR);
            $prepare->bindParam(':end_date', $array['end_date'], PDO::PARAM_STR);
            $prepare->bindParam(':priority', $array['priority'], PDO::PARAM_STR);
            $prepare->bindParam(':pack_size', $array['pack_size'], PDO::PARAM_STR);
            $prepare->bindParam(':pack_qty', $array['pack_qty'], PDO::PARAM_STR);
            $prepare->bindParam(':unpack_qty', $array['unpack_qty'], PDO::PARAM_STR);
            $prepare->execute();
            $result = $dbh->lastInsertId();
            foreach ($array['services'] as $value) {
                $dd = [
                    'order_id' => $array['order_id'],
                    'order_item_id' => $result,
                    'service_id' => !empty($value['service']) ? $value['service']['id'] : null,
                    'status_id' => !empty($value['status']) ? $value['status'] : null,
                    'employee_id' => !empty($value['employeeSelect']) ? $value['employeeSelect']['id'] : null,
                    'assign_date' => !empty($value['employeeSelect']) ? date('Y-m-d') : null,
                    'cost' => !empty($value['cost']) ? $value['cost'] : 0,
                    'price' => !empty($value['price']) ? $value['price'] : 0,
                    'quantity' => 1,
                    'flag' => 1, // service
                ];
                $this->createOrderService($dd);
            }
            foreach ($array['raw_items'] as $value) {
                $dd = [
                    'order_id' => $array['order_id'],
                    'order_item_id' => $result,
                    'service_id' => !empty($value['product']) ? $value['product']['id'] : null,
                    'status_id' => !empty($value['status']) ? $value['status'] : null,
                    'employee_id' => null,
                    'assign_date' => null,
                    'cost' => !empty($value['cost']) ? $value['cost'] : 0,
                    'price' => !empty($value['price']) ? $value['price'] : 0,
                    'quantity' => !empty($value['qty']) ? $value['qty'] : 1,
                    'flag' => 2, // raw_item
                    'shopId' => $array['shopId'],
                    'owner_id' => $array['shopId'],
                    'product_id' => !empty($value['product']) ? $value['product']['id'] : null,
                    'inventory_quantity' => !empty($value['inventory_quantity']) ? $value['inventory_quantity'] : 0,
                ];
                $this->createOrderService($dd);
            }
            if ($array['status'] != 1) {
                $inventoryQuantity = isset($array['inventory_quantity']) ? (float)$array['inventory_quantity'] : (float)$array['quantity'];
                if ($inventoryQuantity > 0) {
                    // ── INVENTORY: log the sale as stock OUT ──
                    $inventory = new Inventory();
                    $inventory->logMovement([
                        'product_id'    => (int)$array['product_id'],
                        'shop_id'       => (int)$array['shopId'],
                        'owner_id'      => (int)$array['owner_id'],
                        'movement_type' => Inventory::SALE,
                        'quantity'      => $inventoryQuantity,
                        'ref_type'      => Inventory::REF_ORDER,
                        'ref_id'        => (int)$array['order_id'],
                        'note'          => 'Sale order item',
                        'created_by'    => (int)$array['owner_id'],
                    ]);

                    if (!empty($customer['linked_shop'])) {
                        // ── INVENTORY: log SUPPLY (stock IN) on the linked shop ──
                        $inventory->logMovement([
                            'product_id'    => (int)$array['product_id'],
                            'shop_id'       => (int)$customer['linked_shop'],
                            'owner_id'      => (int)$array['owner_id'],
                            'movement_type' => Inventory::SUPPLY,
                            'quantity'      => $inventoryQuantity,
                            'ref_type'      => Inventory::REF_ORDER,
                            'ref_id'        => (int)$array['order_id'],
                            'note'          => 'Auto-supply from linked shop order',
                            'created_by'    => (int)$array['owner_id'],
                        ]);
                    }
                }
            }
            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }


    public function makeTransaction($array)
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $stmt = "INSERT INTO `{$this->table_transaction}` (`user_id`, `customer_id`, `amount`, `payment_date`, `order_id`, `shopId`) VALUES (:user_id, :customer_id, :amount, :payment_date, :order_id, :shopId)";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':user_id', $array['user_id'], PDO::PARAM_STR);
            $prepare->bindParam(':customer_id', $array['customer_id'], PDO::PARAM_STR);
            $prepare->bindParam(':amount', $array['amount'], PDO::PARAM_STR);
            $prepare->bindParam(':payment_date', $array['payment_date'], PDO::PARAM_STR);
            $prepare->bindParam(':order_id', $array['order_id'], PDO::PARAM_STR);
            $prepare->bindParam(':shopId', $array['shopId'], PDO::PARAM_STR);
            $prepare->execute();
            $result = $dbh->lastInsertId();
            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    public function getTransactionsByOIds($array)
    {
        $arr = implode(',', $array);
        $dbh = $this->connectionPool->getConnection();
        try {
            $stmt = "SELECT * FROM `{$this->table_transaction}` WHERE order_id IN ($arr)";
            $prepare = $dbh->prepare($stmt);
            $prepare->execute();
            $result = $prepare->fetchAll(PDO::FETCH_ASSOC);
            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }


    public function runQuery()
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $stmt = "ALTER TABLE `orders` CHANGE `paid_amount` `paid_amount` FLOAT(11) NULL DEFAULT NULL, CHANGE `discount` `discount` FLOAT(11) NOT NULL, CHANGE `gst` `gst` FLOAT(11) NULL DEFAULT NULL, CHANGE `service_charges` `service_charges` FLOAT(11) NULL DEFAULT NULL;
            ALTER TABLE `order_items` CHANGE `discount` `discount` FLOAT NOT NULL DEFAULT '0';";
            $prepare = $dbh->prepare($stmt);
            // $prepare->bindParam(':id', $id, PDO::PARAM_STR);
            $prepare->execute();
            // $result['order'] = $prepare->fetch(PDO::FETCH_ASSOC);
            // if (!empty($result['order'])) {
            //     $stmt = "SELECT item.*, p.full_name AS product_title FROM `{$this->table_sub}` AS item LEFT JOIN products AS p ON item.product_id = p.id WHERE item.order_id=:id";
            //     $prepare = $dbh->prepare($stmt);
            //     $prepare->bindParam(':id', $id, PDO::PARAM_STR);
            //     $prepare->execute();
            //     $result['order_items'] = $prepare->fetchAll(PDO::FETCH_ASSOC);
            //     $c = new Customers();
            //     $result['customer'] = $c->getCustomer($result['order']['customer_id']);
            // }
            return true;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }
    public function getReturnOrder($id, $disableConcat = false)
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            // $this->runQuery();
            $stmt = "SELECT * FROM `{$this->table_ro}` WHERE id=:id";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':id', $id, PDO::PARAM_STR);
            $prepare->execute();
            $result['order'] = $prepare->fetch(PDO::FETCH_ASSOC);
            if (!empty($result['order'])) {
                $full_name = '';
                if ($disableConcat) {
                    $full_name .= ", p.full_name AS product_title";
                } else {
                    $full_name .= ", concat(p.id, ' | ', p.full_name) AS product_title";
                }
                $stmt = "SELECT item.* $full_name FROM `{$this->table_rp}` AS item LEFT JOIN products AS p ON item.product_id = p.id WHERE item.order_id=:id";
                $prepare = $dbh->prepare($stmt);
                $prepare->bindParam(':id', $id, PDO::PARAM_STR);
                $prepare->execute();
                $result['order_items'] = $prepare->fetchAll(PDO::FETCH_ASSOC);
                $de = new DoubleEntry();
                if ($result['order']['is_supplier'] == 2) {
                    $c = new Suppliers();
                    $result['customer'] = $c->getSupplier($result['order']['customer_id']);
                } else {
                    $c = new Customers();
                    $result['customer'] = $c->getCustomer($result['order']['customer_id']);
                }
                $result['transactions'] = $de->getReturnTransactionsByAccountId($result['order']['id'], $result['customer']['account_id']);
            }
            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }
    public function getOrderServices($params = [])
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $stmt = "SELECT b.*, s.full_name as serviceName, p.full_name as productName FROM `{$this->table_oservice}` as b left join `{$this->table_services}` as s on s.id=b.service_id and b.flag = 1 left join `{$this->table_pro}` as p on p.id=b.service_id and b.flag = 2 where b.`order_id` = :order_id";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':order_id', $params['order_id'], PDO::PARAM_STR);
            $prepare->execute();
            $result = $prepare->fetchAll(PDO::FETCH_ASSOC);
            $response = [];
            $empIds = [];

            foreach ($result as $k => $v) {
                $result[$k]['qty'] = $v['quantity'];
                if ($v['flag'] == 1) {
                    $result[$k]['service'] = ['full_name' => $v['serviceName'], 'id' => $v['service_id']];
                } elseif ($v['flag'] == 2) {
                    $result[$k]['product'] = ['full_name' => $v['productName'], 'id' => $v['service_id']];
                }
                if (!empty($v['employee_id'])) {
                    $empIds[] = $v['employee_id'];
                }
            }


            if (!empty($empIds)) {
                $employeesObj = new Employees();
                $employees = $employeesObj->getEmployees($params['shopId']);
                $emp = [];
                foreach ($employees as $em) {
                    $emp[$em['id']] = $em;
                }
                foreach ($result as $k => $v) {
                    if (!empty($v['employee_id']) && !empty($emp[$v['employee_id']])) {
                        $result[$k]['employeeSelect'] = $emp[$v['employee_id']];
                    }
                }
            }

            foreach ($result as $fal) {
                $response[$fal['order_item_id']][$fal['flag']][] = $fal;
            }

            return $response;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    public function getOrder($id, $disableConcat = false)
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $result = [];
            // $this->runQuery();
            $stmt = "SELECT * FROM `{$this->table}` WHERE id=:id ";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':id', $id, PDO::PARAM_STR);
            $prepare->execute();
            $result['order'] = $prepare->fetch(PDO::FETCH_ASSOC);;
            if (!empty($result['order'])) {
                $full_name = '';
                if ($disableConcat) {
                    $full_name .= ", p.full_name AS product_title";
                } else {
                    $full_name .= ", concat(p.id, ' | ', p.full_name) AS product_title";
                }
                $stmt = "SELECT item.*, p.product_type, p.id as product_id $full_name FROM `{$this->table_sub}` AS item LEFT JOIN products AS p ON item.product_id = p.id WHERE item.order_id=:id";
                $prepare = $dbh->prepare($stmt);
                $prepare->bindParam(':id', $id, PDO::PARAM_STR);
                $prepare->execute();
                $result['order_items'] = $prepare->fetchAll(PDO::FETCH_ASSOC);
                $services = $this->getOrderServices(['shopId' => $result['order']['shopId'], 'order_id' => $id]);
                foreach ($result['order_items'] as $key => $val) {
                    $result['order_items'][$key]['expected_dates']['startDate'] = $val['start_date'];
                    $result['order_items'][$key]['expected_dates']['endDate'] = $val['end_date'];
                    if ($services[$val['id']][1]) { // service
                        $result['order_items'][$key]['services'] = $services[$val['id']][1];
                    }
                    if ($services[$val['id']][2]) { // raw
                        $result['order_items'][$key]['raw_items'] = $services[$val['id']][2];
                    }
                }
                $c = new Customers();
                $de = new DoubleEntry();
                $result['customer'] = $c->getCustomer($result['order']['customer_id']);
                $result['transactions'] = $de->getPaymentTransactionsByAccountId($result['order']['id'], $result['customer']['account_id']);
            }
            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    public function getCustomerById($id, $shopId)
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $stmt = "SELECT * FROM `{$this->table_customers}` WHERE id=:id AND shopId = :shopId";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':id', $id, PDO::PARAM_STR);
            $prepare->bindParam(':shopId', $shopId, PDO::PARAM_STR);
            $prepare->execute();
            $result = $prepare->fetch(PDO::FETCH_ASSOC);
            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    public function userOrders($shopId, $params, $flag = null, $ignore = true)
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $toCondition = "";
            if ($ignore) {
                if (!empty($params['to'])) {
                    $toCondition .= " AND DATE(o.order_date) BETWEEN '" . $params['from'] . "' AND '" . $params['to'] . "'";
                } else if (!empty($date)) {
                    $toCondition .= " AND DATE(o.order_date) BETWEEN '" . $params['from'] . "' AND '" . $params['from'] . "'";
                }
            }
            $flagCondition = "";
            if (!empty($flag)) {
                $flagCondition .= " AND o.status=$flag ";
            }

            
            if ($params['orderType'] == 'cash') {
                $toCondition .= " AND o.paid_amount > 0 and o.status = 2 ";
            }
            if ($params['orderType'] == 'credit') {
                $toCondition .= " AND o.price > 0 and o.price != o.discount and o.paid_amount = 0 AND o.status != 1";
            }
            if ($params['orderType'] == 'park') { // all parked
                $toCondition = " ";
                $flagCondition = " AND o.status = 1 ";
            }
            if ($params['orderType'] == 'sample') {
                $toCondition .= " AND o.price = o.discount ";
            }

            // The shop scope is kept OUT of $toCondition. Searching by bill number or
            // customer name deliberately replaces the date/type filters — you are after
            // one specific bill, not a range — but it used to assign over $toCondition
            // and take ` AND o.shopId=:shopId ` with it. :shopId was still bound below,
            // against a statement that no longer contained the placeholder, so every
            // such search died with "Invalid parameter number: number of bound variables
            // does not match number of tokens" instead of returning the bill.
            $shopCondition = $params['orderType'] == 'linked'
                ? " AND o.linked_shop = :shopId "
                : " AND o.shopId=:shopId ";

            if (!empty($params['orderId'])) {
                $toCondition = " AND o.order_custom_id = :orderId ";
            }
            if (!empty($params['customer_name'])) {
                $toCondition = " AND o.customer_name != '' AND o.customer_name LIKE :customerName ";
            }

            $stmt = "SELECT o.*, full_name, account_id, is_default FROM `{$this->table}` AS o LEFT JOIN customers AS c ON c.id = o.customer_id WHERE ((o.flag = 1) or (o.flag = 2 and o.status IN (5,6,7))) " . $toCondition . ' ' . $shopCondition . ' ' . $flagCondition . ' ORDER BY id desc';
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':shopId', $shopId, PDO::PARAM_STR);
            if (!empty($params['orderId'])) {
                $prepare->bindValue(':orderId', $params['orderId'], PDO::PARAM_STR);
            }
            if (!empty($params['customer_name'])) {
                $prepare->bindValue(':customerName', '%' . $params['customer_name'] . '%', PDO::PARAM_STR);
            }
            $prepare->execute();
            $result = $prepare->fetchAll(PDO::FETCH_ASSOC);
            $orderIds = [];
            $accountIds = [];
            foreach ($result as $order) {
                if ($order['status'] != 1) {
                    if (!empty($order['id'])) {
                        $orderIds[] = $order['id'];
                    }
                    if (!empty($order['account_id'])) {
                        $accountIds[] = $order['account_id'];
                    }
                }
            }
            if (!empty($orderIds) && !empty($accountIds) &&  !empty($shopId)) {
                $de = new DoubleEntry();
                $list = $de->getDebitEntriesByOrderIds(array_unique($orderIds), array_unique($accountIds), $shopId);
                // $result[0]['list'] = $list;
                $finalList = [];
                foreach ($list as $li) {
                    $finalList[$li['order_ref']][$li['payment_mode']] = $li['amount'];
                }
                foreach ($result as $key => $order) {
                    $result[$key]['prices'] = $finalList[$order['id']];
                }
            }

            if(!empty($orderIds)) {
                $stmt2 = "SELECT concat(p.id, ' x ', sub.quantity) as product_title, p.full_name, o.id FROM `{$this->table}` AS o LEFT JOIN `{$this->table_sub}` as sub ON sub.order_id = o.id left join `{$this->table_pro}` as p on p.id=sub.product_id WHERE o.id IN (" . implode(',', $orderIds) . ") ORDER BY o.id desc";
                $prepare2 = $dbh->prepare($stmt2);
                $prepare2->execute();
                $result2 = $prepare2->fetchAll(PDO::FETCH_ASSOC);
                $list = [];
                foreach ($result2 as $o) {
                    if(!empty($o['product_title'])) {
                        $list[$o['id']][] = $o['product_title'];
                    }
                }
                foreach ($result as $key => $order) {
                    $result[$key]['items'] = $list[$order['id']];
                }   
            }
            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }
    public function userReturnOrders($shopId, $params)
    {
        $dbh = $this->connectionPool->getConnection();
        try {

            $toCondition = "";
            if (!empty($params['to'])) {
                $toCondition .= " AND DATE(o.return_date) BETWEEN '" . $params['from'] . "' AND '" . $params['to'] . "'";
            } else if (!empty($date)) {
                $toCondition .= " AND DATE(o.return_date) BETWEEN '" . $params['from'] . "' AND '" . $params['from'] . "'";
            }

            if (!empty($params['orderId'])) {
                $toCondition = " AND o.id='" . $params['orderId'] . "' ";
            }
            // Like the orders list: a name search looks across all dates. It matches the
            // name typed on the return or, for a customer return, the linked customer.
            if (!empty($params['customer_name'])) {
                $toCondition = " AND (o.customer_name LIKE :customerName OR (o.is_supplier != 2 AND c.full_name LIKE :customerName2)) ";
            }

            if (!empty($params['deleted'])) {
                // deleted from either tab (own returns or ones linked to this shop)
                $toCondition .= " AND (o.shopId=:shopId OR o.main_shop_rid=" . (int)$shopId . ") ";
            } else if (!empty($params['orderType'])) {
                $toCondition .= " AND o.main_shop_rid=:shopId ";
            } else {
                $toCondition .= " AND o.shopId=:shopId ";
            }


            // flag 99 = deleted return
            $flagCondition = !empty($params['deleted']) ? "o.flag = 99" : "o.flag IN (1, 2)";

            $stmt = "SELECT o.*, o.amount as price, full_name, account_id FROM `{$this->table_ro}` AS o LEFT JOIN customers AS c ON c.id = o.customer_id WHERE ($flagCondition) " . $toCondition . '  ' . '  ORDER BY id desc';
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':shopId', $shopId, PDO::PARAM_STR);
            if (!empty($params['customer_name'])) {
                $prepare->bindValue(':customerName', '%' . $params['customer_name'] . '%', PDO::PARAM_STR);
                $prepare->bindValue(':customerName2', '%' . $params['customer_name'] . '%', PDO::PARAM_STR);
            }
            $prepare->execute();
            $result = $prepare->fetchAll(PDO::FETCH_ASSOC);
            $orderIds = [];
            $accountIds = [];
            foreach ($result as $order) {
                if (!empty($order['id'])) {
                    $orderIds[] = $order['id'];
                }
                if (!empty($order['account_id'])) {
                    $accountIds[] = $order['account_id'];
                }
            }
            if (!empty($orderIds) && !empty($accountIds) &&  !empty($shopId)) {
                $de = new DoubleEntry();
                $list = $de->getDebitEntriesByReturnIds($orderIds, $accountIds, $shopId);
                // $result[0]['list'] = $list;
                $finalList = [];
                foreach ($list as $li) {
                    $finalList[$li['return_ref']][$li['payment_mode']] = $li['amount'];
                }
                foreach ($result as $key => $order) {
                    $result[$key]['prices'] = $finalList[$order['id']];
                }
            }
            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    public function ordersReport($shopId, $date, $to, $ids = [], $publisher_id = null, $account_id = null, $report = '')
    {
        $dbh = $this->connectionPool->getConnection();
        try {

            $toCondition = " AND o.order_date>='" . $date . "' AND o.order_date<='" . $to . "' ";

            if (!empty($report) && $report == 'sample') {
                $toCondition .= " AND o.price = o.discount ";
            }
            if (!empty($account_id) || !empty($publisher_id) || !empty($ids)) {
                if (!empty($ids)) {
                    $toCondition .= " AND sub.product_id IN (" . implode(',', $ids) . ") ";
                }
                if (!empty($publisher_id)) {
                    $toCondition .= " AND p.publisher_id= $publisher_id ";
                }
                if (!empty($account_id)) {
                    $toCondition .= " AND o.customer_id=c.id and c.account_id=$account_id ";
                }
                $stmt = "SELECT sub.*, o.order_custom_id, o.order_date, p.full_name as productName, c.full_name, o.customer_name FROM `{$this->table_sub}` AS sub left join `{$this->table_pro}` as p on p.id = sub.product_id left join `{$this->table}` as o on sub.order_id = o.id LEFT JOIN customers AS c ON c.id = o.customer_id WHERE o.shopId=:shopId " . $toCondition . ' and o.flag = 1 ORDER BY o.order_date asc, sub.quantity desc';
            } else {
                $stmt = "SELECT o.*, full_name FROM `{$this->table}` AS o LEFT JOIN customers AS c ON c.id = o.customer_id WHERE o.shopId=:shopId " . $toCondition . ' and o.flag = 1 ORDER BY id asc';
            }
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':shopId', $shopId, PDO::PARAM_STR);
            $prepare->execute();
            $result = $prepare->fetchAll(PDO::FETCH_ASSOC);
            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    public function inventoryReturnReport($shopId, $date, $to, $type)
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $toCondition = " AND DATE(rp.datetime)>='" . $date . "' AND DATE(rp.datetime)<='" . $to . "'";
            $stmt = "SELECT sum(rp.quantity) AS quantity, sum(rp.quantity * rp.price) AS total, p.full_name AS product_name, rp.price FROM `{$this->table_rp}` AS rp LEFT JOIN `{$this->table_pro}` AS p on rp.product_id = p.id WHERE rp.shopId=:shopId " . $toCondition . ' and rp.type =:type group by rp.product_id ORDER BY rp.id desc';
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':shopId', $shopId, PDO::PARAM_STR);
            $prepare->bindParam(':type', $type, PDO::PARAM_STR);
            $prepare->execute();
            $result = $prepare->fetchAll(PDO::FETCH_ASSOC);
            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    public function returnToHeadoffice($id)
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $stmt = "UPDATE `{$this->table_rp}` SET type=3 WHERE id=:id AND type=2";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':id', $id, PDO::PARAM_STR);
            $prepare->execute();
            $result = $prepare->rowCount();
            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }
    public function reconcileBill($id, $recon)
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $stmt = "UPDATE `{$this->table}` SET recon=:recon WHERE id=:id";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':id', $id, PDO::PARAM_STR);
            $prepare->bindParam(':recon', $recon, PDO::PARAM_STR);
            $prepare->execute();
            $result = $prepare->rowCount();
            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    public function getReturnRecord($id)
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $stmt = "SELECT * FROM `{$this->table_ro}` WHERE id=:id";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':id', $id, PDO::PARAM_STR);
            $prepare->execute();
            $result = $prepare->fetch(PDO::FETCH_ASSOC);
            $items = $this->getFaultyReturnProducts($result['id']);
            return ['data' => $result, 'items' => $items];
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    public function getFaultyReturnProducts($id)
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $stmt = "SELECT rp.product_id, sum(quantity) as quantity, p.full_name as product_name FROM `{$this->table_rp}` AS rp LEFT JOIN `{$this->table_pro}` AS p ON rp.product_id=p.id WHERE rp.order_id = :id GROUP BY product_id ORDER BY rp.id desc";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':id', $id, PDO::PARAM_STR);
            $prepare->execute();
            $result = $prepare->fetchAll(PDO::FETCH_ASSOC);
            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    public function getReturnRecords($array = [])
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $stmt = "SELECT * FROM `{$this->table_ro}` where flag=1 and owner_id=:owner_id";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':owner_id', $array['owner_id'], PDO::PARAM_STR);
            $prepare->execute();
            $result = $prepare->fetchAll(PDO::FETCH_ASSOC);
            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    public function getFaultyProductsById($array)
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $ids = implode(',', $array);
            $stmt = "SELECT id FROM `{$this->table_rp}` WHERE product_id IN (" . $ids . ")";
            $prepare = $dbh->prepare($stmt);
            $prepare->execute();
            $result = $prepare->fetchAll(PDO::FETCH_ASSOC);
            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    public function getFaultyProducts()
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $stmt = "SELECT rp.product_id, rp.id, sum(quantity) as quantity, p.full_name as product_name FROM `{$this->table_rp}` AS rp LEFT JOIN `{$this->table_pro}` AS p ON rp.product_id=p.id GROUP BY product_id ORDER BY rp.id desc";
            $prepare = $dbh->prepare($stmt);
            $prepare->execute();
            $result = $prepare->fetchAll(PDO::FETCH_ASSOC);
            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    public function makeReturn($array)
    {
        // $idJson = json_encode($ids);

        $dbh = $this->connectionPool->getConnection();
        try {

            $ref_no = !empty($array['ref_no']) ? $array['ref_no'] : null;
            $flag = $array['flag'];
            if (!empty($array['id'])) {
                $stmt = "UPDATE `{$this->table_ro}` SET `amount`=:amount, `paid`=:paid, `discount`=:discount, `ref_no`=:ref_no, `shopId`=:shopId, `main_shop_rid`=:main_shop_rid, `owner_id`=:owner_id, `order_id`=:order_id, `customer_id`=:customer_id, `customer_name`=:customer_name, `return_date`=:return_date, `return_type`=:return_type, `is_supplier`=:is_supplier, `flag`=:flag, `show_bundle`=:show_bundle where id=:id";
            } else {
                $stmt = "INSERT INTO `{$this->table_ro}` (`amount`, `paid`, `discount`, `ref_no`, `shopId`, `main_shop_rid`, `owner_id`, `order_id`, `customer_id`, `customer_name`, `return_date`, `return_type`, `is_supplier`, `flag`, `show_bundle`) VALUES (:amount, :paid, :discount, :ref_no, :shopId, :main_shop_rid, :owner_id, :order_id, :customer_id, :customer_name, :return_date, :return_type, :is_supplier, :flag, :show_bundle)";
            }
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':amount', $array['amount'], PDO::PARAM_STR);
            $prepare->bindParam(':paid', $array['paid'], PDO::PARAM_STR);
            $prepare->bindParam(':discount', $array['discount'], PDO::PARAM_STR);
            $prepare->bindParam(':ref_no', $ref_no, PDO::PARAM_STR);
            $prepare->bindParam(':shopId', $array['shopId'], PDO::PARAM_STR);
            $prepare->bindParam(':main_shop_rid', $array['main_shop_rid'], PDO::PARAM_STR);
            $prepare->bindParam(':return_date', $array['return_date'], PDO::PARAM_STR);
            $prepare->bindParam(':owner_id', $array['owner_id'], PDO::PARAM_STR);
            $prepare->bindParam(':order_id', $array['order_id'], PDO::PARAM_STR);
            $prepare->bindParam(':customer_id', $array['customer_id'], PDO::PARAM_STR);
            $prepare->bindParam(':customer_name', $array['customer_name'], PDO::PARAM_STR);
            $prepare->bindParam(':return_type', $array['return_type'], PDO::PARAM_STR);
            $prepare->bindParam(':is_supplier', $array['is_supplier'], PDO::PARAM_STR);
            $prepare->bindParam(':flag', $flag, PDO::PARAM_STR);
            $prepare->bindParam(':show_bundle', $array['show_bundle'], PDO::PARAM_STR);
            if (!empty($array['id'])) {
                $prepare->bindParam(':id', $array['id'], PDO::PARAM_STR);
            }
            $prepare->execute();

            if (!empty($array['id'])) {
                $result = $array['id'];
            } else {
                $result = $dbh->lastInsertId();
            }

            return $result;
        } catch (PDOException $e) {
            die("Error!: here" . $e->getMessage() . "<br/>");
        }
    }


    public function ordersReportSummery($shopId, $date, $to, $publisher_id = null, $product_id = [], $report = '')
    {
        $dbh = $this->connectionPool->getConnection();
        try {

            $toCondition = " AND o.order_date>='" . $date . "' AND o.order_date<='" . $to . "'";

            if (!empty($report) && $report == 'sample') {
                $toCondition .= " AND o.price = o.discount ";
            }

            $join = "";
            if (!empty($publisher_id) || !empty($product_id)) {
                $join = " LEFT JOIN `{$this->table_sub}` AS oi ON oi.order_id=o.id LEFT JOIN `{$this->table_pro}` AS p on p.id=oi.product_id ";
            }
            if (!empty($publisher_id)) {
                $toCondition .= " and p.publisher_id = $publisher_id ";
            }
            if (!empty($product_id)) {
                $ids = implode(',', $product_id);
                $toCondition .= " and p.id IN( $ids ) ";
            }

            $stmt = "SELECT count(o.id) AS total, ROUND(SUM(o.price), 2) AS gross, ROUND(SUM(o.discount), 2) AS dist, ROUND(SUM(o.paid_amount), 2) AS paid, ROUND(SUM(o.`price` - o.`discount` - o.`paid_amount`), 2) AS balance FROM `{$this->table}` AS o " . $join . " WHERE o.shopId=:shopId " . $toCondition . ' and o.flag = 1 ORDER BY o.id desc';
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':shopId', $shopId, PDO::PARAM_STR);
            $prepare->execute();
            $result = $prepare->fetch(PDO::FETCH_ASSOC);
            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    public function ordersReportProductWise($shopId, $date, $to, $publisher_id = null, $product_id = [], $report = '')
    {
        $dbh = $this->connectionPool->getConnection();
        try {

            $summery = $this->ordersReportSummery($shopId, $date, $to, $publisher_id, $product_id, $report);

            $toCondition = " AND o.order_date>='" . $date . "' AND o.order_date<='" . $to . "'";

            if (!empty($report) && $report == 'sample') {
                $toCondition .= " AND o.price = o.discount ";
            }
            if (!empty($publisher_id)) {
                $toCondition .= " and p.publisher_id = $publisher_id ";
            }
            if (!empty($product_id)) {
                $ids = implode(',', $product_id);
                $toCondition .= " and p.id IN( $ids ) ";
            }


            $stmt = "SELECT oi.product_id, oi.price AS price, sum(oi.quantity) AS quantity, p.full_name  FROM `{$this->table}` AS o LEFT JOIN `{$this->table_sub}` AS oi ON oi.order_id=o.id LEFT JOIN `{$this->table_pro}` AS p on p.id=oi.product_id  WHERE o.shopId=:shopId " . $toCondition . ' and o.flag = 1 GROUP BY oi.product_id ORDER BY oi.quantity desc';
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':shopId', $shopId, PDO::PARAM_STR);
            $prepare->execute();
            $result = $prepare->fetchAll(PDO::FETCH_ASSOC);
            return ['summery' => $summery, 'rows' => $result];
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }
    public function stockAuditProductWise($shopId, $date, $to, $publisher_id = null, $product_id = [])
    {
        $dbh = $this->connectionPool->getConnection();
        try {

            $supply = new Supply();

            $supplyReport = $supply->ordersReportProductWise($shopId, $date, $to, $publisher_id, $product_id);
            $returnReport = $this->returnReportAuditProductWise($shopId, $date, $to, $publisher_id, $product_id);
            $summery = $this->ordersReportSummery($shopId, $date, $to, $publisher_id, $product_id);
            $stock = $this->auditStockInHandProductWise($shopId, $publisher_id, $product_id);


            $toCondition = " AND o.order_date>='" . $date . "' AND o.order_date<='" . $to . "'";

            if (!empty($report) && $report == 'sample') {
                $toCondition .= " AND o.price = o.discount ";
            }
            if (!empty($publisher_id)) {
                $toCondition .= " and p.publisher_id = $publisher_id ";
            }
            if (!empty($product_id)) {
                $ids = implode(',', $product_id);
                $toCondition .= " and p.id IN( $ids ) ";
            }


            $stmt = "SELECT oi.product_id, oi.price AS price, sum(oi.quantity) AS quantity, p.full_name  FROM `{$this->table}` AS o LEFT JOIN `{$this->table_sub}` AS oi ON oi.order_id=o.id LEFT JOIN `{$this->table_pro}` AS p on p.id=oi.product_id WHERE o.shopId=:shopId " . $toCondition . ' and o.flag = 1 GROUP BY oi.product_id ORDER BY sum(oi.quantity) desc';
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':shopId', $shopId, PDO::PARAM_STR);
            $prepare->execute();
            $result = $prepare->fetchAll(PDO::FETCH_ASSOC);

            $item = [];
            foreach ($supplyReport['rows'] as $key => $value) {
                $item[$value['product_id']]['full_name'] = $value['full_name'];
                $item[$value['product_id']]['product_id'] = $value['product_id'];
                $item[$value['product_id']]['purchase_qty'] = $value['quantity'];
            }
            foreach ($result as $key => $value) {
                $item[$value['product_id']]['full_name'] = $value['full_name'];
                $item[$value['product_id']]['product_id'] = $value['product_id'];
                $item[$value['product_id']]['sale_qty'] = $value['quantity'];
            }
            foreach ($returnReport as $product_id => $value) {
                if (empty($item[$product_id]['full_name'])) {
                    $item[$product_id]['full_name'] = $value['full_name'];
                }
                if (empty($item[$product_id]['product_id'])) {
                    $item[$product_id]['product_id'] = $value['product_id'];
                }
                $item[$product_id]['purchase_return'] = $value['purchase_return'];
                $item[$product_id]['sale_return'] = $value['sale_return'];
            }
            foreach ($stock as $product_id => $value) {
                $item[$product_id]['full_name'] = $value['full_name'];
                $item[$product_id]['publisherName'] = $value['publisherName'];
                if (empty($item[$product_id]['product_id'])) {
                    $item[$product_id]['product_id'] = $value['product_id'];
                }
                $item[$product_id]['in_hand'] = $value['in_hand'];
            }
            $final = [];
            foreach ($item as $val) {
                $val['purchase_balance'] = $val['purchase_qty'] - $val['purchase_return'];
                $val['sale_balance'] = $val['sale_qty'] - $val['sale_return'];
                $val['audit_qty'] = $val['purchase_balance'] - $val['sale_balance'];
                $final[] = $val;
            }

            array_multisort(array_column($final, 'audit_qty'), SORT_ASC, $final);

            return ['summery' => $summery, 'rows' => $final];
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }
    public function auditStockInHandProductWise($shopId, $publisher_id = null, $product_id = [])
    {
        $dbh = $this->connectionPool->getConnection();
        try {

            $toCondition = "";

            if (!empty($publisher_id)) {
                $toCondition .= " and p.publisher_id = $publisher_id ";
            }
            if (!empty($product_id)) {
                $ids = implode(',', $product_id);
                $toCondition .= " and p.id IN( $ids ) ";
            }


            $stmt = "SELECT st.product_id, st.qty - st.stock_out AS quantity, p.full_name, pub.full_name as publisherName  FROM `{$this->table_st}` AS st INNER JOIN `{$this->table_pro}` AS p on p.id=st.product_id LEFT JOIN `{$this->table_publisher}` as pub on p.publisher_id=pub.id  WHERE st.shopId=:shopId " . $toCondition . ' and st.status = 1';
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':shopId', $shopId, PDO::PARAM_STR);
            $prepare->execute();
            $result = $prepare->fetchAll(PDO::FETCH_ASSOC);

            $item = [];
            foreach ($result as $key => $value) {
                $item[$value['product_id']]['publisherName'] = $value['publisherName'];
                $item[$value['product_id']]['full_name'] = $value['full_name'];
                $item[$value['product_id']]['product_id'] = $value['product_id'];
                $item[$value['product_id']]['in_hand'] = $value['quantity'];
            }
            return $item;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    public function returnReportAuditProductWise($shopId, $date, $to, $publisher_id = null, $product_id = [])
    {
        $dbh = $this->connectionPool->getConnection();
        try {

            $toCondition = " AND o.return_date>='" . $date . "' AND o.return_date<='" . $to . "'";

            if (!empty($publisher_id)) {
                $toCondition .= " and p.publisher_id = $publisher_id ";
            }
            if (!empty($product_id)) {
                $ids = implode(',', $product_id);
                $toCondition .= " and p.id IN( $ids ) ";
            }

            $stmt = "SELECT o.id, rp.product_id, o.return_type,  sum(rp.quantity) AS quantity, p.full_name  FROM `{$this->table_ro}` AS o LEFT JOIN `{$this->table_rp}` AS rp ON rp.order_id = o.id LEFT JOIN `{$this->table_pro}` AS p on p.id=rp.product_id  WHERE o.shopId=:shopId " . $toCondition . ' and o.flag IN (1, 2) group by o.return_type, rp.product_id';
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':shopId', $shopId, PDO::PARAM_STR);
            $prepare->execute();
            $result = $prepare->fetchAll(PDO::FETCH_ASSOC);
            $report = [];
            foreach ($result as $key => $row) {

                $report[$row['product_id']][$row['return_type']]['id'] = $row['id'];
                $report[$row['product_id']][$row['return_type']]['full_name'] = $row['full_name'];
                $report[$row['product_id']][$row['return_type']]['product_id'] = $row['product_id'];
                $report[$row['product_id']][$row['return_type']]['return_type'] = $row['return_type'];
                if ($row['return_type'] == 2) {
                    $report[$row['product_id']][$row['return_type']]['purchase_qty'] = $row['quantity'];
                } else {
                    $report[$row['product_id']][$row['return_type']]['sale_qty'] = $row['quantity'];
                }
            }
            $final = [];
            foreach ($report as $product_id => $rows) {
                $final[!empty($rows[1]) ? $rows[1]['product_id'] : $rows[2]['product_id']] = [
                    'product_id' => !empty($rows[2]) ? $rows[2]['product_id'] : $rows[1]['product_id'],
                    'full_name' => !empty($rows[2]) ? $rows[2]['full_name'] : $rows[1]['full_name'],
                    'purchase_return' => !empty($rows[2]) ? $rows[2]['purchase_qty'] : 0,
                    'purchase_return' => !empty($rows[2]) ? $rows[2]['purchase_qty'] : 0,
                    'sale_return' => !empty($rows[1]) ? $rows[1]['sale_qty'] : 0,
                ];
            }
            return $final;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }
    public function returnReportProductWise($shopId, $date, $to)
    {
        $dbh = $this->connectionPool->getConnection();
        try {

            $toCondition = " AND o.return_date>='" . $date . "' AND o.return_date<='" . $to . "'";
            $stmt = "SELECT o.discount as discount_on_return, rp.*, p.full_name, return_date, customer_id, customer_name  FROM `{$this->table_ro}` AS o LEFT JOIN `{$this->table_rp}` AS rp ON rp.order_id = o.id LEFT JOIN `{$this->table_pro}` AS p on p.id=rp.product_id  WHERE o.shopId=:shopId " . $toCondition . ' and o.flag = 2';
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':shopId', $shopId, PDO::PARAM_STR);
            $prepare->execute();
            $result = $prepare->fetchAll(PDO::FETCH_ASSOC);
            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    public function ordersReportDateWise($shopId, $date, $to, $publisher_id = null, $product_id = [])
    {
        $dbh = $this->connectionPool->getConnection();
        try {

            $summery = $this->ordersReportSummery($shopId, $date, $to, $publisher_id, $product_id);

            $toCondition = " AND o.order_date>='" . $date . "' AND o.order_date<='" . $to . "'";
            $join = "";

            if (!empty($publisher_id) || !empty($product_id)) {
                $join = " LEFT JOIN `{$this->table_sub}` AS oi ON oi.order_id=o.id LEFT JOIN `{$this->table_pro}` AS p on p.id=oi.product_id ";
            }
            if (!empty($publisher_id)) {
                $toCondition .= " and p.publisher_id = $publisher_id ";
            }
            if (!empty($product_id)) {
                $ids = implode(',', $product_id);
                $toCondition .= " and p.id IN( $ids ) ";
            }

            $stmt = "SELECT o.order_date, ROUND(sum(o.price), 2) AS price, ROUND(sum(o.discount), 2) AS discount, ROUND(sum(o.paid_amount), 2) AS paid_amount, ROUND(sum(o.price - o.discount - o.paid_amount), 2) AS balance FROM `{$this->table}` AS o " . $join . " WHERE o.shopId=:shopId " . $toCondition . ' and o.flag = 1 GROUP BY o.order_date ORDER BY o.id asc';
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':shopId', $shopId, PDO::PARAM_STR);
            $prepare->execute();
            $result = $prepare->fetchAll(PDO::FETCH_ASSOC);
            return ['summery' => $summery, 'rows' => $result];
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    public function getCustomerOrders($shopId, $customer_id)
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $stmt = "SELECT * FROM `{$this->table}` WHERE shopId=:shopId AND customer_id=:customer_id AND flag = 1 ORDER BY id desc";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':shopId', $shopId, PDO::PARAM_STR);
            $prepare->bindParam(':customer_id', $customer_id, PDO::PARAM_STR);
            $prepare->execute();
            $result = $prepare->fetchAll(PDO::FETCH_ASSOC);
            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    public function manageWallet($array)
    {
        $customer = $this->getCustomerById($array['id'], $array['shopId']);

        if (!empty($customer)) {

            $customer['wallet'] += $array['wallet'];

            $dbh = $this->connectionPool->getConnection();
            try {
                $stmt = "UPDATE `{$this->table_customers}` SET `wallet`=:wallet WHERE id=:id";
                $prepare = $dbh->prepare($stmt);
                $prepare->bindParam(':wallet', $customer['wallet'], PDO::PARAM_STR);
                $prepare->bindParam(':id', $array['id'], PDO::PARAM_STR);
                $prepare->execute();
                $result = $prepare->rowCount();
                return $result;
            } catch (PDOException $e) {
                die("Error!: " . $e->getMessage() . "<br/>");
            }
        } else {
            return false;
        }
    }



    public function changeOrderFlag($array)
    {
        $id = $array['id'];
        $reason = $array['reason'];
        $flag = $array['flag'];
        $dbh = $this->connectionPool->getConnection();
        try {
            $stmt = "UPDATE `{$this->table}` SET `reason`=:reason, `flag`=:flag WHERE id=:id";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':reason', $reason, PDO::PARAM_STR);
            $prepare->bindParam(':flag', $flag, PDO::PARAM_STR);
            $prepare->bindParam(':id', $id, PDO::PARAM_STR);
            $prepare->execute();
            $result = $prepare->rowCount();
            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }
    public function changeReturnFlag($array)
    {
        $id = $array['id'];
        $reason = $array['reason'];
        $flag = $array['flag'];

        $dbh = $this->connectionPool->getConnection();
        try {
            $stmt = "UPDATE `{$this->table_ro}` SET `reason`=:reason, `flag`=:flag WHERE id=:id";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':reason', $reason, PDO::PARAM_STR);
            $prepare->bindParam(':flag', $flag, PDO::PARAM_STR);
            $prepare->bindParam(':id', $id, PDO::PARAM_STR);
            $prepare->execute();
            $result = $prepare->rowCount();
            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    public function orderReturn($id, $action)
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $stmt = "UPDATE `{$this->table}` SET `status`=:status, flag = 2 WHERE id=:id";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':status', $action, PDO::PARAM_STR);
            $prepare->bindParam(':id', $id, PDO::PARAM_STR);
            $prepare->execute();
            $result = $prepare->rowCount();
            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    public function prepareReturn($array)
    {

        $customersObj = new Customers();
        $storeObj = new Store();

        $array['flag'] = !empty($array['flag']) ? $array['flag'] : 1;

        $userData = UserInfo();
        $user = $userData['user'];
        $LinkedCustomer = null;
        if (!empty($array['LinkForMainShop'])) {
            $LinkedCustomer = $customersObj->getCustomerByLinkedShop($user['shopId']); // main shop customer's account
        }
        if (!empty($array['returnOrder'])) {
            $order = $this->getReturnOrder($array['returnOrder']);
            if (!empty($order['order']['main_shop_rid'])) {
                $LinkedCustomer = $customersObj->getCustomerByLinkedShop($order['order']['shopId']); // main shop customer's account
            }
        }

        $shopId = (!empty($array['shopId']) ? $array['shopId'] : $user['shopId']);
        $ownerShopId = !empty($LinkedCustomer) ? $LinkedCustomer['shopId'] : (!empty($array['shopId']) ? $array['shopId'] : $user['shopId']);

        $array['supplierId'] = !empty($LinkedCustomer) ? $LinkedCustomer['id'] : $array['supplierId'];
        $array['supplierName'] = empty($array['supplierName']) && !empty($LinkedCustomer) ? $LinkedCustomer['full_name'] : $array['supplierName'];

        $selectedStoreDATA = $storeObj->getStore($shopId);
        $storeDATA = $storeObj->getStore($ownerShopId);


        $shopAccounts = new ShopAccounts();
        $products = new Products();
        $doubleEntry = new DoubleEntry();
        $supplierId = $array['supplierId'];

        $purchaseValue = $array['subTotal'];
        $discount = !empty($array['discount']) ? $array['discount'] : 0;
        $givenDiscount = !empty($array['givenDiscount']) ? $array['givenDiscount'] : 0;
        $discount += $givenDiscount;
        $productsValue = $purchaseValue;
        $payment_amount = !empty($array['payment_amount']) ? $array['payment_amount'] : 0;

        $returnType = !empty($LinkedCustomer) ? 1 : (!empty($array['return_type']) ? $array['return_type'] : 1); // 1 = sale return, 2 = purchase return
        $isSupplier = !empty($LinkedCustomer) ? 1 : (!empty($array['is_supplier']) ? $array['is_supplier'] : 1); // 1 = customer, 2 = supplier
        $supplierObj = $isSupplier == 1 ? new Customers() : new Suppliers();
        $accountsData = $shopAccounts->getSAs($storeDATA['id']);
        $storeAccounts = [];
        foreach ($accountsData as $a) {
            $storeAccounts[$a['key_value']] = $a['account_id'];
        }

        $returnDate = $selectedStoreDATA['sale_date'];

        if (!empty($array['returnOrder'])) {

            $order = $this->getReturnOrder($array['returnOrder']);

            if (!empty($order['order']['id'])) {
                $currentStatus = $order['order']['flag'];

                // An approved return keeps its own date (and so does its ledger);
                // a draft is only dated when it is approved, on the current sale date.
                if ($currentStatus == 2) {
                    $returnDate = $order['order']['return_date'];
                }
                $isBecomingParked = $array['flag'] != 2;

                if (in_array($currentStatus, [2])) { // approve 
                    $inventory = new Inventory();
                    if ($isBecomingParked) {
                        // ── INVENTORY: reverse the previously approved return entries when moving back to draft/parked.
                        $inventory->reverseByRef(
                            Inventory::REF_RETURN_ORDER,
                            (int)$order['order']['id'],
                            (int)$storeDATA['owner_id'],
                            'Rollback before re-processing return order #' . $order['order']['id']
                        );
                    } else {
                        $oldEntries = [];
                        foreach ($order['order_items'] as $item) {
                            $qty = (float)$item['quantity'];
                            if ($qty <= 0) {
                                continue;
                            }
                            if ($returnType == 2) {
                                // Purchase/supply return: stock went OUT via SALE movement
                                $oldEntries[] = [
                                    'product_id' => $item['product_id'],
                                    'shop_id' => $shopId,
                                    'movement_type' => Inventory::SALE,
                                    'quantity' => $qty,
                                ];
                            } elseif (!empty($LinkedCustomer)) {
                                // Sale return routed to owner shop: RETURN_IN at owner + SALE at current shop
                                $oldEntries[] = [
                                    'product_id' => $item['product_id'],
                                    'shop_id' => $ownerShopId,
                                    'movement_type' => Inventory::RETURN_IN,
                                    'quantity' => $qty,
                                ];
                                $oldEntries[] = [
                                    'product_id' => $item['product_id'],
                                    'shop_id' => $shopId,
                                    'movement_type' => Inventory::SALE,
                                    'quantity' => $qty,
                                ];
                            } else {
                                // Simple sale return: RETURN_IN at this shop
                                $oldEntries[] = [
                                    'product_id' => $item['product_id'],
                                    'shop_id' => $shopId,
                                    'movement_type' => Inventory::RETURN_IN,
                                    'quantity' => $qty,
                                ];
                            }
                        }

                        $newEntries = [];
                        foreach ($array['items'] as $value) {
                            $qty = (float)$value['qty'] + (!empty($value['unpack_qty']) ? (float)$value['unpack_qty'] : 0);
                            if ($qty <= 0) {
                                continue;
                            }
                            if ($returnType == 2) {
                                $newEntries[] = [
                                    'product_id' => $value['product_id'],
                                    'shop_id' => $shopId,
                                    'movement_type' => Inventory::SALE,
                                    'quantity' => $qty,
                                ];
                            } elseif (!empty($LinkedCustomer)) {
                                $newEntries[] = [
                                    'product_id' => $value['product_id'],
                                    'shop_id' => $ownerShopId,
                                    'movement_type' => Inventory::RETURN_IN,
                                    'quantity' => $qty,
                                ];
                                $newEntries[] = [
                                    'product_id' => $value['product_id'],
                                    'shop_id' => $shopId,
                                    'movement_type' => Inventory::SALE,
                                    'quantity' => $qty,
                                ];
                            } else {
                                $newEntries[] = [
                                    'product_id' => $value['product_id'],
                                    'shop_id' => $shopId,
                                    'movement_type' => Inventory::RETURN_IN,
                                    'quantity' => $qty,
                                ];
                            }
                        }

                        $oldMap = $this->aggregateInventoryEntries($oldEntries);
                        $newMap = $this->aggregateInventoryEntries($newEntries);
                        $reverseMovements = $this->getInventoryReverseMovements($oldMap, $newMap, $inventory);
                        foreach ($reverseMovements as $movement) {
                            $inventory->logMovement([
                                'product_id' => $movement['product_id'],
                                'shop_id' => $movement['shop_id'],
                                'owner_id' => (int)$storeDATA['owner_id'],
                                'movement_type' => $movement['movement_type'],
                                'quantity' => (float)$movement['quantity'],
                                'ref_type' => Inventory::REF_RETURN_ORDER,
                                'ref_id' => (int)$order['order']['id'],
                                'note' => 'Partial rollback before re-processing return order #' . $order['order']['id'],
                                'created_by' => (int)$storeDATA['owner_id'],
                            ]);
                        }
                    }
                }

                $this->deleteReturnOrderItem($order['order']['id']);
                // Only retire the ledger when the return goes back to draft. An approved
                // edit re-posts onto the same transaction ids below, keeping the bill's
                // place in the ledger, which is ordered by transaction id.
                if ($isBecomingParked) {
                    $doubleEntry->deleteTransactionByReturnId($array['returnOrder']);
                }
            }
        }

        $returnId = $this->makeReturn([
            "id" => $array['returnOrder'],
            "amount" => $purchaseValue,
            "paid" => $payment_amount,
            "discount" => $discount,
            "flag" => $array['flag'],
            "shopId" => $shopId,
            "main_shop_rid" => !empty($LinkedCustomer['shopId']) ? $LinkedCustomer['shopId'] : null,
            "return_date" => $returnDate,
            "owner_id" => $storeDATA['owner_id'],
            'show_bundle' => !empty($array['show_bundle']) ? 1 : 0,
            "order_id" => !empty($array['order_id']) ? $array['order_id'] : null,
            "customer_id" => $supplierId,
            "customer_name" => $array['supplierName'],
            "return_type" => $returnType,
            "is_supplier" => $isSupplier
        ]);

        $remainingOldReturnQty = [];
        // Only carry forward old quantities when the return was already approved (had inventory logged).
        // Draft returns (flag=1) have no ledger entries, so all items must be treated as new.
        if (!empty($order['order']['id']) && (int)$order['order']['flag'] === 2) {
            foreach ($order['order_items'] as $item) {
                $qty = (float)$item['quantity'];
                if ($qty > 0) {
                    $remainingOldReturnQty[$item['product_id']] = ($remainingOldReturnQty[$item['product_id']] ?? 0) + $qty;
                }
            }
        }

        $products = [];
        foreach ($array['items'] as $value) {
            $quantity = (float)$value['qty'] + (!empty($value['unpack_qty']) ? (float)$value['unpack_qty'] : 0);
            $inventoryQuantity = 0;
            if (!empty($remainingOldReturnQty[$value['product_id']])) {
                if ($quantity > $remainingOldReturnQty[$value['product_id']]) {
                    $inventoryQuantity = $quantity - $remainingOldReturnQty[$value['product_id']];
                    $remainingOldReturnQty[$value['product_id']] = 0;
                } else {
                    $remainingOldReturnQty[$value['product_id']] -= $quantity;
                }
            } else {
                $inventoryQuantity = $quantity;
            }

            $products[] = [
                'user_id' => $user['id'],
                'shopId' => $shopId,
                'order_id' => $returnId,
                'product_id' => $value['product_id'],
                'quantity' => $quantity,
                'inventory_quantity' => $inventoryQuantity,
                "owner_id" => $storeDATA['owner_id'],
                'pack_size' => !empty($value['pack_size']) ? $value['pack_size'] : 0,
                'pack_qty' => !empty($value['pack_qty']) ? $value['pack_qty'] : 0,
                'unpack_qty' => !empty($value['unpack_qty']) ? $value['unpack_qty'] : 0,
                'price' => $value['price'],
                'discount_type' => !empty($value['discount_type']) ? $value['discount_type'] : 1,
                'discount_value' => !empty($value['discount_value']) ? $value['discount_value'] : 0,
                'discount' => !empty($value['discount']) ? $value['discount'] : 0,
                'type' => 1,
            ];
        }

        $returnOrder = $this->getReturnOrder($returnId);

        $res = [];
        foreach ($products as $row) {
            $res[$row['product_id']][] = $this->orderReturnAll($row, $returnType == 1 ? false : true, !empty($LinkedCustomer['shopId']) ? $LinkedCustomer['shopId'] : null, $array['flag']);
        }

        if ($returnOrder['order']['flag'] == 2) {
            if ($isSupplier == 1) {
                $supplier = $supplierObj->getCustomer($supplierId);
            } else {
                $supplierObj = new Suppliers();
                $supplier = $supplierObj->getSupplier($supplierId);
            }

            $config = [
                'description' => !empty($array['summery']) ? $array['summery'] : ($returnType == 1 ? "Sale Return PLACED" : "Purchase Return PLACED"),
                'transaction_type' => ($returnType == 1 ? 'SALE_RETURN' : 'PURCHASE_RETURN'),
                'shop_entry' => 'D',
                'customer_entry' => 'C',
                'customer_cash_entry' => 'D',
                'shop_cash_entry' => 'C',
            ];

            if ($returnType == 2) {
                $config['shop_entry'] = 'C';
                $config['customer_entry'] = 'D';
                $config['customer_cash_entry'] = 'C';
                $config['shop_cash_entry'] = 'D';
            }

            $makeTransaction = [
                'description' => $config['description'],
                'transaction_date' => $returnOrder['order']['return_date'],
                'reference' => $array['ref_no'],
                'transaction_type' => $config['transaction_type'],
                'shopId' => $ownerShopId,
                'created_by' => $_SESSION['user_credentials']['id'],
                'return_ref' => $returnId
            ];

            // Update the transaction this return already owns rather than minting a new id;
            // anything else it used to own is retired.
            $existingTransactionIds = $doubleEntry->getReusableTransactionIdsByReturnId($returnId);
            $makeTransactionId = $doubleEntry->upsertTransaction(
                isset($existingTransactionIds[0]) ? $existingTransactionIds[0] : null,
                $makeTransaction
            );
            for ($i = 1; $i < count($existingTransactionIds); $i++) {
                $doubleEntry->retireTransaction($existingTransactionIds[$i]);
            }


            $assetPrice = $productsValue; // D 1000
            $saleDiscount = $discount; // C 200
            $returnAmount = $purchaseValue - $discount; // C 800

            $entry = [
                'transaction_id' => $makeTransactionId,
                'account_id' => $storeAccounts['assets'],
                'entry_type' => $config['shop_entry'],
                'description' => '',
                'amount' => $assetPrice, // 2000
                'payment_mode' => $array['payment_mode'],
                'user_id' => $_SESSION['user_credentials']['id'],
            ];

            $a[] = $doubleEntry->makeEntry($entry);

            $entry = [
                'transaction_id' => $makeTransactionId,
                'account_id' => $supplier['account_id'],
                'entry_type' => $config['customer_entry'],
                'description' => '',
                'amount' => $returnAmount,
                'payment_mode' => $array['payment_mode'],
                'user_id' => $_SESSION['user_credentials']['id'],
            ];

            $a[] = $doubleEntry->makeEntry($entry);

            if (!empty($saleDiscount)) {
                // saleDiscount credit entry
                $entry = [
                    'transaction_id' => $makeTransactionId,
                    'account_id' => $returnType == 1 ? $storeAccounts['sale_discount'] : $storeAccounts['purchase_discount'],
                    'entry_type' => $config['customer_entry'], // as per customer
                    'description' => '',
                    'amount' => $saleDiscount, // 200 @ 10%
                    'payment_mode' => $array['payment_mode'],
                    'user_id' => $_SESSION['user_credentials']['id'],
                ];
                $a[] = $doubleEntry->makeEntry($entry);
            }


            // assets debit entry - debit
            // liability payable entry - credit
            // purchase discount entry - credit


            if (!empty($payment_amount)) {
                // $makeTransactionId = $doubleEntry->makeTransaction($makeTransaction);
                // payable credit entry
                $entry = [
                    'transaction_id' => $makeTransactionId,
                    'account_id' => $supplier['account_id'],
                    'entry_type' => $config['customer_cash_entry'],
                    'description' => '',
                    'amount' => $payment_amount,
                    'payment_mode' => $array['payment_mode'],
                    'user_id' => $_SESSION['user_credentials']['id'],
                ];
                $a[] = $doubleEntry->makeEntry($entry);
                // cash credit entry
                $entry = [
                    'transaction_id' => $makeTransactionId,
                    'account_id' => $returnType == 1 ? $storeAccounts['sale_returns'] : $storeAccounts['purchase_returns'],
                    'entry_type' => $config['shop_cash_entry'],
                    'description' => '',
                    'amount' => $payment_amount, // 200 @ 10%
                    'payment_mode' => $array['payment_mode'],
                    'user_id' => $_SESSION['user_credentials']['id'],
                ];
                $a[] = $doubleEntry->makeEntry($entry);
            }

            $newsletter = new Newsletter();
            $newsletter->send([
                'subject' => $config['description'],
                'body' => $newsletter->drawReturn($returnId),
                'sentTo' => [['email' => !empty($supplier['email']) ? $supplier['email'] : 'zia.pccr@yahoo.com', 'name' => $array['supplierName']]],
                'ccEmails' => [['email' => $storeDATA['company_email'], 'name' => $storeDATA['full_name']]],
                'client' => $storeDATA['full_name'],
                'labels' => [$makeTransaction['transaction_type']]
            ]);
        }

        return ['status' => 200, 'message' => 'successfully done', 'order' => ['id' => $returnId, 'linked_shop' => $supplier['linked_shop'], 'shopId' => $LinkedCustomer]];
    }

    public function getProductSales($params = [])
    {
        $shopId = $params['shopId'];
        $product_id = $params['product_id'];
        $dbh = $this->connectionPool->getConnection();
        try {
            $toCondition = "";
            if (!empty($product_id)) {
                $toCondition .= " and p.id IN( $product_id ) ";
            }
            $stmt = "SELECT o.id, o.order_custom_id, oi.product_id, o.order_date, oi.price AS price, oi.discount, oi.discount_type, oi.quantity AS quantity, p.full_name, c.full_name as customerName  FROM `{$this->table}` AS o LEFT JOIN `{$this->table_sub}` AS oi ON oi.order_id=o.id LEFT JOIN `{$this->table_pro}` AS p on p.id=oi.product_id LEFT JOIN customers AS c ON c.id = o.customer_id WHERE o.shopId=:shopId " . $toCondition . " and o.flag = 1 ORDER BY o.order_date desc";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':shopId', $shopId, PDO::PARAM_STR);
            $prepare->execute();
            $result = $prepare->fetchAll(PDO::FETCH_ASSOC);
            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    public function getProductReturns($params = [])
    {
        $shopId = $params['shopId'];
        $product_id = $params['product_id'];
        $dbh = $this->connectionPool->getConnection();
        try {
            $toCondition = "";
            if (!empty($product_id)) {
                $toCondition .= " and p.id IN( $product_id ) ";
            }
            $stmt = "SELECT o.id, oi.product_id, o.return_date, oi.price AS price, oi.discount, oi.discount_type, oi.quantity AS quantity, p.full_name, c.full_name as customerName, s.name as supplierName  FROM `{$this->table_ro}` AS o LEFT JOIN `{$this->table_rp}` AS oi ON oi.order_id=o.id LEFT JOIN `{$this->table_pro}` AS p on p.id=oi.product_id LEFT JOIN customers AS c ON c.id = o.customer_id and o.is_supplier != 2 LEFT JOIN `{$this->table_suppliers}` AS s ON s.id = o.customer_id and o.is_supplier = 2  WHERE o.shopId=:shopId " . $toCondition . " and o.flag IN (1, 2) ORDER BY o.return_date desc";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':shopId', $shopId, PDO::PARAM_STR);
            $prepare->execute();
            $result = $prepare->fetchAll(PDO::FETCH_ASSOC);
            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    /**
     * findDuplicateOrders — finds orders with duplicate reference numbers
     *
     * @param int $shopId Optional: limit to specific shop
     * @param string $criteria 'ref_no' or 'customer_date' (customer_name + order_date)
     * @return array Array of duplicate groups, each containing order IDs
     */
    public function findDuplicateOrders(int $shopId = null, string $criteria = 'ref_no'): array
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $where = "";
            $params = [];

            if ($shopId) {
                $where = "WHERE shopId = :shopId";
                $params[':shopId'] = $shopId;
            }

            if ($criteria === 'ref_no') {
                // Find orders with same ref_no (non-empty)
                $stmt = "SELECT ref_no, GROUP_CONCAT(id ORDER BY id) as order_ids, COUNT(*) as count
                         FROM `{$this->table}`
                         WHERE ref_no IS NOT NULL AND ref_no != '' $where
                         GROUP BY ref_no
                         HAVING COUNT(*) > 1
                         ORDER BY ref_no";
            } elseif ($criteria === 'customer_date') {
                // Find orders with same customer_name and order_date
                $stmt = "SELECT CONCAT(customer_name, '_', DATE(order_date)) as key_field,
                                GROUP_CONCAT(id ORDER BY id) as order_ids, COUNT(*) as count
                         FROM `{$this->table}`
                         WHERE customer_name IS NOT NULL AND customer_name != '' $where
                         GROUP BY key_field
                         HAVING COUNT(*) > 1
                         ORDER BY key_field";
            } else {
                throw new Exception("Invalid criteria: $criteria");
            }

            $prepare = $dbh->prepare($stmt);
            foreach ($params as $key => $value) {
                $prepare->bindValue($key, $value, PDO::PARAM_INT);
            }
            $prepare->execute();
            $duplicates = $prepare->fetchAll(PDO::FETCH_ASSOC);

            // Format the results
            $result = [];
            foreach ($duplicates as $dup) {
                $orderIds = explode(',', $dup['order_ids']);
                $result[] = [
                    'criteria' => $criteria,
                    'key' => $criteria === 'ref_no' ? $dup['ref_no'] : $dup['key_field'],
                    'count' => $dup['count'],
                    'order_ids' => array_map('intval', $orderIds),
                    'orders' => $this->getOrdersByIds($orderIds, $dbh)
                ];
            }

            return $result;

        } catch (PDOException $e) {
            die("Orders::findDuplicateOrders error: " . $e->getMessage());
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    /**
     * getOrdersByIds — helper method to get order details for multiple IDs
     */
    private function getOrdersByIds(array $ids, $dbh = null): array
    {
        $ownConnection = ($dbh === null);
        if ($ownConnection) {
            $dbh = $this->connectionPool->getConnection();
        }

        try {
            $placeholders = str_repeat('?,', count($ids) - 1) . '?';
            $stmt = "SELECT id, order_custom_id, customer_name, ref_no, order_date, status, price, paid_amount
                     FROM `{$this->table}`
                     WHERE id IN ($placeholders)
                     ORDER BY id";

            $prepare = $dbh->prepare($stmt);
            $prepare->execute($ids);
            $orders = $prepare->fetchAll(PDO::FETCH_ASSOC);

            return $orders;

        } catch (PDOException $e) {
            die("Orders::getOrdersByIds error: " . $e->getMessage());
        } finally {
            if ($ownConnection) {
                $this->connectionPool->releaseConnection($dbh);
            }
        }
    }

    /**
     * deleteDuplicateOrders — deletes duplicate orders, keeping the most recent one
     *
     * @param array $duplicateGroups Array from findDuplicateOrders()
     * @param bool $dryRun If true, just return what would be deleted without actually deleting
     * @return array Results of the operation
     */
    public function deleteDuplicateOrders(array $duplicateGroups, bool $dryRun = true): array
    {
        $results = [
            'deleted_orders' => [],
            'kept_orders' => [],
            'errors' => [],
            'total_processed' => 0,
            'dry_run' => $dryRun
        ];

        foreach ($duplicateGroups as $group) {
            $orderIds = $group['order_ids'];

            // Keep the order with the highest ID (most recent)
            $keepId = max($orderIds);
            $deleteIds = array_diff($orderIds, [$keepId]);

            $results['kept_orders'][] = $keepId;
            $results['total_processed'] += count($deleteIds);

            if (!$dryRun) {
                foreach ($deleteIds as $orderId) {
                    try {
                        $this->deleteOrder($orderId);
                        $results['deleted_orders'][] = $orderId;
                    } catch (Exception $e) {
                        $results['errors'][] = "Failed to delete order $orderId: " . $e->getMessage();
                    }
                }
            } else {
                $results['deleted_orders'] = array_merge($results['deleted_orders'], $deleteIds);
            }
        }

        return $results;
    }

    /**
     * deleteOrder — deletes an order and all related data (items, services, transactions, inventory)
     */
    public function deleteOrder(int $orderId): bool
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $dbh->beginTransaction();

            // Get order details first
            $order = $this->getOrder($orderId);
            if (!$order) {
                throw new Exception("Order $orderId not found");
            }

            // Delete order items
            $stmt = "DELETE FROM `{$this->table_sub}` WHERE order_id = :order_id";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':order_id', $orderId, PDO::PARAM_INT);
            $prepare->execute();

            // Delete order services
            $stmt = "DELETE FROM `{$this->table_oservice}` WHERE order_id = :order_id";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':order_id', $orderId, PDO::PARAM_INT);
            $prepare->execute();

            // Delete transactions
            $doubleEntry = new DoubleEntry();
            $doubleEntry->deleteTransactionByOrderId($orderId);

            // Reverse inventory if order was completed
            if (in_array($order['order']['status'], [2, 8, 9])) {
                $inventory = new Inventory();
                $inventory->reverseByRef(
                    Inventory::REF_ORDER,
                    $orderId,
                    $order['order']['user_id'] ?? 1,
                    "Deleting order #$orderId",
                    $dbh
                );
            }

            // Finally delete the order
            $stmt = "DELETE FROM `{$this->table}` WHERE id = :id";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':id', $orderId, PDO::PARAM_INT);
            $prepare->execute();

            $dbh->commit();
            return true;

        } catch (Exception $e) {
            $dbh->rollBack();
            throw $e;
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    /**
     * rollbackReturnStock — reverses whatever stock this return still has in the
     * inventory ledger. Safe to call repeatedly: reverseByRef only posts the net
     * outstanding quantity, so a return already rolled back is left untouched.
     */
    public function rollbackReturnStock(int $returnId, int $createdBy, string $note = ''): void
    {
        $inventory = new Inventory();
        $inventory->reverseByRef(
            Inventory::REF_RETURN_ORDER,
            $returnId,
            $createdBy,
            $note ?: "Deleting return order #$returnId"
        );
    }

    public function deleteReturnOrder(int $returnId): bool
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $dbh->beginTransaction();

            $order = $this->getReturnOrder($returnId);
            if (empty($order['order']['id'])) {
                throw new Exception("Return order $returnId not found");
            }

            // Reverse inventory if the return was approved (flag = 2)
            if ((int)$order['order']['flag'] === 2) {
                $inventory = new Inventory();
                $inventory->reverseByRef(
                    Inventory::REF_RETURN_ORDER,
                    $returnId,
                    (int)($order['order']['owner_id'] ?? $order['order']['customer_id'] ?? 1),
                    "Deleting return order #$returnId",
                    $dbh
                );
            }

            // Delete double-entry transactions
            $doubleEntry = new DoubleEntry();
            $doubleEntry->deleteTransactionByReturnId($returnId);

            // Delete product_returns rows
            $stmt = "DELETE FROM `{$this->table_rp}` WHERE order_id = :id";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindValue(':id', $returnId, PDO::PARAM_INT);
            $prepare->execute();

            // Delete the return_orders row
            $stmt = "DELETE FROM `{$this->table_ro}` WHERE id = :id";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindValue(':id', $returnId, PDO::PARAM_INT);
            $prepare->execute();

            $dbh->commit();
            return true;

        } catch (Exception $e) {
            $dbh->rollBack();
            throw $e;
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    /**
     * Item-level margin for the informal profit report.
     *
     * Margin is taken straight off the order line: (price - discount - pprice)
     * per unit. `discount` is stored as a per-unit rupee amount for both
     * discount types, which is why it subtracts directly -- see
     * salesProductsReport.php, which totals the same way.
     *
     * $groupBy: '' (totals only), 'publisher' or 'customer'.
     */
    public function getItemMargin($shopId, $from, $to, $groupBy = '', $limit = 0)
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $shopId = (int) $shopId;

            // Park / Cancelled / Deleted are not sales. Nor is a bill whose
            // order-level discount wipes out its whole value -- those are stock
            // write-offs ("Stock Out Adjustment") entered as zero-value bills.
            $statusCond = "AND o.status NOT IN (1, 3, 4)
                           AND NOT (o.price > 0 AND o.discount >= o.price)"
                        // Samples, donations and promotions are giveaways, not sales.
                        . $this->giveawayCondition($shopId);

            $select = "";
            $group  = "";
            if ($groupBy === 'publisher') {
                $select = "COALESCE(pub.full_name, 'No Publisher') AS label, p.publisher_id AS label_id,";
                $group  = "GROUP BY p.publisher_id, label";
            } elseif ($groupBy === 'customer') {
                $select = "COALESCE(NULLIF(o.customer_name,''), c.full_name, 'Walk-in') AS label, o.customer_id AS label_id,";
                $group  = "GROUP BY o.customer_id, label";
            }

            // STRAIGHT_JOIN pins the join order. None of orders, order_items or
            // products has an index beyond its primary key, so if MySQL starts from
            // `orders` it rescans all of order_items for every bill -- minutes, not
            // seconds. Reading order_items once and looking the rest up by primary
            // key is always fast. The result is identical either way.
            $stmt = "SELECT $select
                            COUNT(DISTINCT o.id)          AS orders,
                            COUNT(DISTINCT oi.product_id) AS products,
                            SUM(oi.quantity)              AS units,
                            SUM((oi.price - oi.discount) * oi.quantity * sub.keep_factor) AS sale_value,
                            SUM(COALESCE(p.pprice, 0) * oi.quantity)                     AS cost_value,
                            SUM((oi.price - oi.discount) * oi.quantity * sub.keep_factor
                                - COALESCE(p.pprice, 0) * oi.quantity)                   AS profit,
                            SUM(CASE WHEN COALESCE(p.pprice, 0) = 0
                                     THEN (oi.price - oi.discount) * oi.quantity ELSE 0 END)    AS profit_without_cost,
                            SUM(CASE WHEN COALESCE(p.pprice, 0) = 0 THEN oi.quantity ELSE 0 END) AS units_without_cost
                     FROM `{$this->table_sub}` oi
                     STRAIGHT_JOIN `{$this->table}` o ON o.id = oi.order_id
                     STRAIGHT_JOIN `{$this->table_pro}` p ON p.id = oi.product_id AND p.is_stock_item = 1
                     STRAIGHT_JOIN (
                         SELECT s2.order_id,
                                CASE WHEN s2.subtotal > 0
                                     THEN GREATEST(0, 1 - (o2.discount / s2.subtotal))
                                     ELSE 1 END AS keep_factor
                         FROM (
                             SELECT oi2.order_id, SUM((oi2.price - oi2.discount) * oi2.quantity) AS subtotal
                             FROM `{$this->table_sub}` oi2
                             GROUP BY oi2.order_id
                         ) s2
                         STRAIGHT_JOIN `{$this->table}` o2 ON o2.id = s2.order_id
                         WHERE o2.shopId = :shopId2
                           AND DATE(o2.order_date) BETWEEN :fromDate2 AND :toDate2
                     ) sub ON sub.order_id = o.id
                     " . ($groupBy === 'publisher' ? "LEFT JOIN `{$this->table_publisher}` pub ON pub.id = p.publisher_id" : "") . "
                     " . ($groupBy === 'customer'  ? "LEFT JOIN `{$this->table_customers}` c ON c.id = o.customer_id" : "") . "
                     WHERE o.shopId = :shopId
                       AND o.flag = 1
                       $statusCond
                       AND DATE(o.order_date) BETWEEN :fromDate AND :toDate
                     $group";

            if ($groupBy !== '') {
                $stmt .= " ORDER BY profit DESC";
                if ($limit > 0) {
                    $stmt .= " LIMIT " . (int) $limit;
                }
            }

            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':shopId', $shopId, PDO::PARAM_INT);
            $prepare->bindParam(':shopId2', $shopId, PDO::PARAM_INT);
            $prepare->bindParam(':fromDate', $from, PDO::PARAM_STR);
            $prepare->bindParam(':toDate', $to, PDO::PARAM_STR);
            $prepare->bindParam(':fromDate2', $from, PDO::PARAM_STR);
            $prepare->bindParam(':toDate2', $to, PDO::PARAM_STR);
            $prepare->execute();

            if ($groupBy === '') {
                $row = $prepare->fetch(PDO::FETCH_ASSOC);
                return $row ?: [
                    'orders' => 0, 'products' => 0, 'units' => 0, 'sale_value' => 0,
                    'cost_value' => 0, 'profit' => 0, 'profit_without_cost' => 0,
                    'units_without_cost' => 0,
                ];
            }
            return $prepare->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    /**
     * Margin given back on returns in the period, on the same per-unit basis,
     * so it can be deducted from the sales margin above.
     *
     * Only sale returns (return_type = 1). A purchase return (type 2) is goods
     * sent back to a supplier -- even when the counterparty is a customer
     * account, such as a shop that both buys from and sells to us -- and the
     * ledger posts it as PURCHASE_RETURN, not as a sale reversal.
     */
    public function getReturnMargin($shopId, $from, $to)
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $shopId = (int) $shopId;
            $stmt = "SELECT COUNT(DISTINCT ro.id) AS returns_count,
                            SUM(pr.quantity)      AS units,
                            SUM((pr.price - pr.discount) * pr.quantity)                AS sale_value,
                            SUM((pr.price - pr.discount - COALESCE(p.pprice, 0)) * pr.quantity) AS profit
                     FROM `{$this->table_ro}` ro
                     JOIN `{$this->table_rp}` pr ON pr.order_id = ro.id
                     JOIN `{$this->table_pro}` p ON p.id = pr.product_id AND p.is_stock_item = 1
                     WHERE ro.shopId = :shopId
                       AND ro.flag = 2
                       AND ro.return_type = 1
                       AND DATE(ro.return_date) BETWEEN :fromDate AND :toDate";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':shopId', $shopId, PDO::PARAM_INT);
            $prepare->bindParam(':fromDate', $from, PDO::PARAM_STR);
            $prepare->bindParam(':toDate', $to, PDO::PARAM_STR);
            $prepare->execute();
            $row = $prepare->fetch(PDO::FETCH_ASSOC);
            return $row ?: ['returns_count' => 0, 'units' => 0, 'sale_value' => 0, 'profit' => 0];
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    /**
     * Sales booked through amount-entry rows (is_stock_item = 0). Their revenue
     * is real but they carry no meaningful cost, so they are reported on their
     * own rather than dragging the margin down with a nonsense purchase price.
     */
    public function getNonStockSales($shopId, $from, $to)
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $shopId = (int) $shopId;
            $stmt = "SELECT COUNT(DISTINCT oi.product_id) AS products,
                            SUM(oi.quantity) AS units,
                            SUM((oi.price - oi.discount) * oi.quantity) AS sale_value
                     FROM `{$this->table}` o
                     JOIN `{$this->table_sub}` oi ON oi.order_id = o.id
                     JOIN `{$this->table_pro}` p  ON p.id = oi.product_id AND p.is_stock_item = 0
                     WHERE o.shopId = :shopId
                       AND o.flag = 1
                       AND o.status NOT IN (1, 3, 4)
                       AND NOT (o.price > 0 AND o.discount >= o.price)
                       " . $this->giveawayCondition($shopId) . "
                       AND DATE(o.order_date) BETWEEN :fromDate AND :toDate";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':shopId', $shopId, PDO::PARAM_INT);
            $prepare->bindParam(':fromDate', $from, PDO::PARAM_STR);
            $prepare->bindParam(':toDate', $to, PDO::PARAM_STR);
            $prepare->execute();
            $row = $prepare->fetch(PDO::FETCH_ASSOC);
            return $row ?: ['products' => 0, 'units' => 0, 'sale_value' => 0];
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    /**
     * Customers whose "sales" are goods given away -- samples, donations and
     * promotions. Marked by customers.is_giveaway, set from the Update Customer
     * page; the ids are resolved once per shop per request.
     */
    private static $giveawayIds = [];

    public function getGiveawayCustomerIds($shopId)
    {
        $shopId = (int) $shopId;
        if (isset(self::$giveawayIds[$shopId])) {
            return self::$giveawayIds[$shopId];
        }
        $dbh = $this->connectionPool->getConnection();
        try {
            $stmt = "SELECT id FROM `{$this->table_customers}`
                     WHERE shopId = :shopId AND is_giveaway = 1";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':shopId', $shopId, PDO::PARAM_INT);
            $prepare->execute();
            self::$giveawayIds[$shopId] = array_map('intval', $prepare->fetchAll(PDO::FETCH_COLUMN));
            return self::$giveawayIds[$shopId];
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    /**
     * SQL fragment that drops giveaway customers' bills -- or, with $only,
     * keeps nothing but them.
     */
    public function giveawayCondition($shopId, $only = false, $alias = 'o')
    {
        $ids = $this->getGiveawayCustomerIds($shopId);
        if (empty($ids)) {
            return $only ? " AND 1 = 0 " : " ";
        }
        $in = implode(',', $ids);
        return $only
            ? " AND $alias.customer_id IN ($in) "
            : " AND ($alias.customer_id IS NULL OR $alias.customer_id NOT IN ($in)) ";
    }

    /**
     * Products sold at a loss in the period, split by cause.
     *
     *   cost_above_list -- the purchase price is at or above the list price, so
     *                      every sale loses money whatever the discount. Almost
     *                      always a data error, e.g. a pack price against a
     *                      per-piece selling price.
     *   discounted      -- the list price covers the cost, but the price actually
     *                      received after line and bill discounts fell below it.
     *                      A genuine loss from discounting.
     *
     * Bill-level discount is spread across each bill exactly as in
     * getItemMargin(), so these losses agree with the profit figure above them.
     */
    public function getLossMakingItems($shopId, $from, $to, $limit = 20)
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $shopId   = (int) $shopId;
            $limit    = (int) $limit;
            $giveaway = $this->giveawayCondition($shopId);

            // STRAIGHT_JOIN pins the join order. None of orders, order_items or
            // products has an index beyond its primary key, so if MySQL starts from
            // `orders` it rescans all of order_items for every bill -- minutes, not
            // seconds. Reading order_items once and looking the rest up by primary
            // key is always fast. The result is identical either way.
            $stmt = "SELECT oi.product_id,
                            p.full_name,
                            p.code,
                            p.price  AS list_price,
                            p.pprice,
                            SUM(oi.quantity)            AS units,
                            SUM(oi.price * oi.quantity) AS billed_value,
                            SUM((oi.price - oi.discount) * oi.quantity * sub.keep_factor) AS sale_value,
                            SUM(COALESCE(p.pprice, 0) * oi.quantity)                     AS cost_value,
                            SUM((oi.price - oi.discount) * oi.quantity * sub.keep_factor
                                - COALESCE(p.pprice, 0) * oi.quantity)                   AS profit
                     FROM `{$this->table_sub}` oi
                     STRAIGHT_JOIN `{$this->table}` o ON o.id = oi.order_id
                     STRAIGHT_JOIN `{$this->table_pro}` p ON p.id = oi.product_id AND p.is_stock_item = 1
                     STRAIGHT_JOIN (
                         SELECT s2.order_id,
                                CASE WHEN s2.subtotal > 0
                                     THEN GREATEST(0, 1 - (o2.discount / s2.subtotal))
                                     ELSE 1 END AS keep_factor
                         FROM (
                             SELECT oi2.order_id, SUM((oi2.price - oi2.discount) * oi2.quantity) AS subtotal
                             FROM `{$this->table_sub}` oi2
                             GROUP BY oi2.order_id
                         ) s2
                         STRAIGHT_JOIN `{$this->table}` o2 ON o2.id = s2.order_id
                         WHERE o2.shopId = :shopId2
                           AND DATE(o2.order_date) BETWEEN :fromDate2 AND :toDate2
                     ) sub ON sub.order_id = o.id
                     WHERE o.shopId = :shopId
                       AND o.flag = 1
                       AND o.status NOT IN (1, 3, 4)
                       AND NOT (o.price > 0 AND o.discount >= o.price)
                       $giveaway
                       AND DATE(o.order_date) BETWEEN :fromDate AND :toDate
                     GROUP BY oi.product_id, p.full_name, p.code, p.price, p.pprice
                     HAVING profit < 0
                     ORDER BY profit ASC";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':shopId', $shopId, PDO::PARAM_INT);
            $prepare->bindParam(':shopId2', $shopId, PDO::PARAM_INT);
            $prepare->bindParam(':fromDate', $from, PDO::PARAM_STR);
            $prepare->bindParam(':toDate', $to, PDO::PARAM_STR);
            $prepare->bindParam(':fromDate2', $from, PDO::PARAM_STR);
            $prepare->bindParam(':toDate2', $to, PDO::PARAM_STR);
            $prepare->execute();

            $groups = [
                'cost_above_list' => ['rows' => [], 'count' => 0, 'loss' => 0.0],
                'discounted'      => ['rows' => [], 'count' => 0, 'loss' => 0.0],
            ];
            foreach ($prepare->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $units = (float) $r['units'];
                $sale  = (float) $r['sale_value'];
                $list  = (float) $r['list_price'];

                // Price actually received per unit, after every discount, and how
                // far that sits below the list price shown beside it. Measured
                // against the list price, not the bill price: a bill can already
                // carry a lower rate than the list before any discount is applied.
                $r['avg_sold_at']    = $units > 0 ? $sale / $units : 0;
                $r['below_list_pct'] = ($list > 0 && $r['avg_sold_at'] < $list)
                    ? (1 - $r['avg_sold_at'] / $list) * 100
                    : null;

                $key = (float) $r['pprice'] >= (float) $r['list_price'] ? 'cost_above_list' : 'discounted';
                $groups[$key]['count']++;
                $groups[$key]['loss'] += (float) $r['profit'];
                if (count($groups[$key]['rows']) < $limit) {
                    $groups[$key]['rows'][] = $r;
                }
            }
            return $groups;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    /**
     * Goods given away to sample, donation and promotion customers.
     *
     * Nothing was earned on them, but the stock left the shop, so they are kept
     * out of the sales margin and their cost is reported -- and deducted -- on
     * its own line.
     */
    public function getGiveawaySummary($shopId, $from, $to, $limit = 15)
    {
        $shopId = (int) $shopId;
        $result = [
            'totals'    => ['bills' => 0, 'units' => 0, 'value_at_price' => 0, 'billed_value' => 0, 'cost_value' => 0],
            'customers' => [],
            'products'  => [],
        ];
        if (empty($this->getGiveawayCustomerIds($shopId))) {
            return $result;
        }

        $dbh = $this->connectionPool->getConnection();
        try {
            $limit = (int) $limit;
            $where = "o.shopId = :shopId
                      AND o.flag = 1
                      AND o.status NOT IN (1, 3, 4)
                      AND DATE(o.order_date) BETWEEN :fromDate AND :toDate"
                   . $this->giveawayCondition($shopId, true);

            $stmt = "SELECT o.customer_id,
                            COALESCE(c.full_name, NULLIF(o.customer_name, ''), 'Unnamed') AS label,
                            COUNT(DISTINCT o.id)                        AS bills,
                            SUM(oi.quantity)                            AS units,
                            SUM(oi.price * oi.quantity)                 AS value_at_price,
                            SUM((oi.price - oi.discount) * oi.quantity) AS billed_value,
                            SUM(COALESCE(p.pprice, 0) * oi.quantity)    AS cost_value
                     FROM `{$this->table}` o
                     JOIN `{$this->table_sub}` oi ON oi.order_id = o.id
                     JOIN `{$this->table_pro}` p  ON p.id = oi.product_id AND p.is_stock_item = 1
                     LEFT JOIN `{$this->table_customers}` c ON c.id = o.customer_id
                     WHERE $where
                     GROUP BY o.customer_id, label
                     ORDER BY cost_value DESC";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':shopId', $shopId, PDO::PARAM_INT);
            $prepare->bindParam(':fromDate', $from, PDO::PARAM_STR);
            $prepare->bindParam(':toDate', $to, PDO::PARAM_STR);
            $prepare->execute();
            $result['customers'] = $prepare->fetchAll(PDO::FETCH_ASSOC);
            foreach ($result['customers'] as $r) {
                foreach (array_keys($result['totals']) as $k) {
                    $result['totals'][$k] += (float) $r[$k];
                }
            }

            $stmt = "SELECT oi.product_id,
                            p.full_name,
                            SUM(oi.quantity)                         AS units,
                            SUM(oi.price * oi.quantity)              AS value_at_price,
                            SUM(COALESCE(p.pprice, 0) * oi.quantity) AS cost_value
                     FROM `{$this->table}` o
                     JOIN `{$this->table_sub}` oi ON oi.order_id = o.id
                     JOIN `{$this->table_pro}` p  ON p.id = oi.product_id AND p.is_stock_item = 1
                     WHERE $where
                     GROUP BY oi.product_id, p.full_name
                     ORDER BY cost_value DESC
                     LIMIT $limit";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':shopId', $shopId, PDO::PARAM_INT);
            $prepare->bindParam(':fromDate', $from, PDO::PARAM_STR);
            $prepare->bindParam(':toDate', $to, PDO::PARAM_STR);
            $prepare->execute();
            $result['products'] = $prepare->fetchAll(PDO::FETCH_ASSOC);

            return $result;
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }

    /**
     * Bills whose order-level discount cancels their whole value -- stock
     * write-offs entered as zero-value orders ("Stock Out Adjustment").
     *
     * They are not sales, so they are kept out of the margin, but the stock did
     * leave the shop, so their cost is reported on its own.
     */
    public function getWriteOffSummary($shopId, $from, $to, $limit = 15)
    {
        $dbh = $this->connectionPool->getConnection();
        try {
            $shopId = (int) $shopId;
            $limit  = (int) $limit;

            $where = "o.shopId = :shopId
                      AND o.flag = 1
                      AND o.status NOT IN (1, 3, 4)
                      AND o.price > 0 AND o.discount >= o.price
                      AND DATE(o.order_date) BETWEEN :fromDate AND :toDate"
                   // A giveaway customer's zero-value bill is reported as a giveaway.
                   . $this->giveawayCondition($shopId);

            $stmt = "SELECT COUNT(DISTINCT o.id) AS orders,
                            SUM(oi.quantity)     AS units,
                            SUM(oi.price * oi.quantity)              AS gross_value,
                            SUM(COALESCE(p.pprice, 0) * oi.quantity) AS cost_value
                     FROM `{$this->table}` o
                     JOIN `{$this->table_sub}` oi ON oi.order_id = o.id
                     JOIN `{$this->table_pro}` p  ON p.id = oi.product_id AND p.is_stock_item = 1
                     WHERE $where";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':shopId', $shopId, PDO::PARAM_INT);
            $prepare->bindParam(':fromDate', $from, PDO::PARAM_STR);
            $prepare->bindParam(':toDate', $to, PDO::PARAM_STR);
            $prepare->execute();
            $totals = $prepare->fetch(PDO::FETCH_ASSOC);
            $totals = $totals ?: ['orders' => 0, 'units' => 0, 'gross_value' => 0, 'cost_value' => 0];

            $stmt = "SELECT o.id AS order_id, o.order_date,
                            COALESCE(NULLIF(o.customer_name,''), 'Unnamed') AS reason,
                            SUM(oi.quantity) AS units,
                            SUM(oi.price * oi.quantity)              AS gross_value,
                            SUM(COALESCE(p.pprice, 0) * oi.quantity) AS cost_value
                     FROM `{$this->table}` o
                     JOIN `{$this->table_sub}` oi ON oi.order_id = o.id
                     JOIN `{$this->table_pro}` p  ON p.id = oi.product_id AND p.is_stock_item = 1
                     WHERE $where
                     GROUP BY o.id, o.order_date, reason
                     ORDER BY cost_value DESC
                     LIMIT $limit";
            $prepare = $dbh->prepare($stmt);
            $prepare->bindParam(':shopId', $shopId, PDO::PARAM_INT);
            $prepare->bindParam(':fromDate', $from, PDO::PARAM_STR);
            $prepare->bindParam(':toDate', $to, PDO::PARAM_STR);
            $prepare->execute();

            return ['totals' => $totals, 'rows' => $prepare->fetchAll(PDO::FETCH_ASSOC)];
        } catch (PDOException $e) {
            die("Error!: " . $e->getMessage() . "<br/>");
        } finally {
            $this->connectionPool->releaseConnection($dbh);
        }
    }
}
