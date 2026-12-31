<?php
session_start();
include_once dirname(__FILE__) . '/../../include/settings.php';
$dentry = new DoubleEntry();
$layout = PrintSettings::load('ledger_party', $shop['id']);
$user = [];
$type = 's';
if ($_GET['t'] == 'c') {
    $type = 'c';
    $customers = new Customers();
    $user = $customers->getUserByAccount($_GET['id']);
} elseif ($_GET['t'] == 's') {
    $suppliers = new Suppliers();
    $user = $suppliers->getUserByAccount($_GET['id']);
} elseif ($_GET['t'] == 'emp') {
    $employees = new Employees();
    $user = $employees->getUserByAccount($_GET['id']);
} elseif ($_GET['t'] == 'e') {
    $expenses = new Categories();
    $user = $expenses->expenseByAccount($_GET['id']);
}

$journel = $dentry->getLedgerByAccountForSummary(['account_id' => $_GET['id'], 'type' => $type, 'user' => $user['account']]);
$summery = $journel['summery'];


$paid = $summery['paid'];
$amount = $summery['due'];
$balance = $summery['balance'];

$url = '?';

foreach ($_GET as $key => $value) {
    $url .= $key . "=" . $value . "&";
}

mainHeader();
?>
<div class="container" ng-controller="coaController">
    <div class="row">
        <div class="col-sm-8">
            <h2>Account Summary <br class="visible-xs" /> <a class="btn btn-primary mt-10" href="<?php echo 'summeryDownload.php' . $url; ?>" target="_blank"><span class="fa fa-file"></span> PDF</a>
                <?php if (empty($user['is_default'])) { ?><a class="btn btn-primary mt-10" href="javascript:void(0)" ng-click="sendSummery()"><span class="fa fa-envelope"></span>&nbsp; {{sending ? 'Sending...' : 'Send Summery'}}</a><?php } ?>
            </h2>
            <p><?php echo $user['full_name']; ?></p>
            <p><?php echo $user['address']; ?> (<?php echo $user['company']; ?>) </p>
            <p>Contact No: <?php echo $user['phoneNumber']; ?></p>
        </div>
        <div class="col-sm-4 form-group">
            <table class="table table-sm table-striped">
                <?php if ($layout->show('tot_opening')) { ?><tr>
                    <td>Openining Balance:</td>
                    <td style="font-weight: bold; font-size: 1.3em" width="140"><?php echo number_format($user['account']['opening_balance'], 0); ?><br /></td>
                </tr><?php } ?>
                <tr>
                    <td>Total Invoices:</td>
                    <td style="font-weight: bold; font-size: 1.3em"><?php echo $summery['total']; ?><br /></td>
                </tr>
                <?php if ($layout->show('tot_amount')) { ?><tr>
                    <td>Total Amount:</td>
                    <td style="font-weight: bold; font-size: 1.3em"><?php echo number_format($amount, 0); ?><br /></td>
                </tr><?php } ?>
                <?php if ($layout->show('tot_paid')) { ?><tr>
                    <td>Total Paid:</td>
                    <td style="font-weight: bold; font-size: 1.3em"><?php echo number_format($paid, 0); ?><br /></td>
                </tr><?php } ?>
                <?php if ($layout->show('tot_closing')) { ?><tr>
                    <td>Closing Balance:</td>
                    <td style="font-weight: bold; font-size: 1.3em"><?php echo number_format($balance, 0); ?></td>
                </tr><?php } ?>
            </table>
        </div>
    </div>
    <!-- <form method="GET" action=""> -->
    <div class="table-responsive" style="height: calc(100vh - 320px); overflow: auto">
        <table width="100%" class="table table-striped">
            <thead style="position: sticky; top: 0">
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
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <tr ng-repeat="row in rows">
                    <?php if ($layout->show('col_tid')) { ?><td>{{row.transaction_id}}</td><?php } ?>
                    <?php if ($layout->show('col_date')) { ?><td>{{row.transaction_date}}</td><?php } ?>
                    <?php if ($layout->show('col_order')) { ?><td>
                        <a ng-if="row.order_ref" href="javascript:void(0)" ng-click="openRecipt(row.order_ref)">{{row.order_custom_id}}</a>
                        <a ng-if="row.supply_ref" href="javascript:void(0)" ng-click="openRecipt2(row.supply_ref)">{{row.supply_ref}}</a>
                        <a ng-if="row.return_ref" href="javascript:void(0)" ng-click="openRecipt3(row.return_ref)">{{row.return_ref}}</a>
                        <a ng-if="!row.order_ref && !row.supply_ref && !row.return_ref && row.transaction_id && 'DIRECT_RECEIVING' == row.transsaction_type" href="javascript:void(0)" ng-click="openRecipt4(row.transaction_id)">{{row.transaction_id}}</a>
                        <a ng-if="!row.order_ref && !row.supply_ref && !row.return_ref && row.transaction_id && ['CASH_DEPOSIT', 'CASH_WITHDRAWAL'].includes(row.transsaction_type)" href="javascript:void(0)" ng-click="openRecipt5(row.transaction_id)">{{row.transaction_id}}</a>
                    </td><?php } ?>
                    <?php if ($layout->show('col_ref')) { ?><td>{{row.reference}}</td><?php } ?>
                    <td>{{row.v_description}}</td>
                    <?php if ($layout->show('col_type')) { ?><td>{{row.transsaction_type}}</td><?php } ?>
                    <?php if ($layout->show('col_debit')) { ?><td style="text-align: right">{{row.debitAmount | number: 0}}</td><?php } ?>
                    <?php if ($layout->show('col_credit')) { ?><td style="text-align: right">{{row.creditAmount | number: 0}}</td><?php } ?>
                    <?php if ($layout->show('col_balance')) { ?><td style="text-align: right; font-weight: bold; font-size: 1.3em" ng-class="{'text-danger': row.balance < 0}">{{row.balance | number: 0}}</td><?php } ?>
                    <td>
                        <?php if ($userData['role'] === 'owner') { ?>
                            <a ng-if="['DIRECT_RECEIVING', 'DIRECT_PAYMENT', 'ROYALTY PAYMENT', 'ADJUSTMENT', 'EXPENSE'].includes(row.transsaction_type) " href="javascript:void(0)" class="btn btn-xs btn-primary" ng-click="addCustomer(row)"><span class="fa fa-pencil"></span></a>
                        <?php } ?>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
    <!-- </form> -->
</div>

<script>
    app.controller('coaController', function($scope, $http, $httpParamSerializerJQLike, $window, $uibModal) {
        var site_url = '<?php echo SITE_URL ?>';
        $scope.rows = <?php echo safe_json_encode($journel['rows']); ?>;
        $scope.startDate = moment('<?php echo $_GET['from']; ?>' || moment());
        $scope.endDate = moment('<?php echo $_GET['to']; ?>' || moment());
        $scope.account_id = <?php echo $_GET['id']; ?>;
        $scope.form = {
            betweenDate: {
                startDate: moment($scope.startDate),
                toDate: moment($scope.toDate),
            }
        };
        $scope.sending = false;
        $scope.setRange = (range) => {
            console.log(range.startDate, )
            $scope.startDate = range.startDate?.format('YYYY-MM-DD');
            $scope.endDate = range.endDate?.format('YYYY-MM-DD');
        }

        $scope.sendSummery = () => {
            $scope.sending = true;
            $http.post('sendSummery.php', $httpParamSerializerJQLike({
                account_id: [$scope.account_id],
                from: '',
                to: '',
                type: 'c',
                customer_name: "<?php echo $user['full_name']; ?>",
            }), {
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded'
                }
            }).then(function(res) {
                $scope.sending = false;
                if (res.data.success) {
                    $scope.alert = {
                        type: 'success',
                        message: res.data.message
                    }
                } else {
                    $scope.alert = {
                        type: 'danger',
                        message: res.data.message
                    }
                }
                // $uibModalInstance.close($scope.form);
            }).catch(err => {

                $scope.alert = {
                    type: 'danger',
                    message: err?.message || err
                }

                $scope.sending = false;
            });
        }

        $scope.addCustomer = function(item) {
            console.log('item', item);
            $scope.form = null
            $uibModal.open({
                ariaLabelledBy: 'modal-title',
                ariaDescribedBy: 'modal-body',
                templateUrl: 'addCustomer.html',
                controller: 'ModalInstanceCtrl',
                resolve: {
                    parentData: function() {
                        return item
                    }
                }
            }).closed.then(function() {
                $window.location.reload();
            });
        };

        $scope.openRecipt = (id) => {
            $window.open("<?php echo SITE_URL; ?>print?id=" + id + "&detail=true&largeView=large", "", "width=800,height=600");
        }

        $scope.openRecipt2 = (id) => {
            $window.open("<?php echo SITE_URL; ?>print/supply.php?id=" + id + "&detail=true&largeView=large", "", "width=800,height=600");
        }

        $scope.openRecipt3 = (id) => {
            $window.open("<?php echo SITE_URL; ?>print/return.php?id=" + id + "&detail=true&largeView=large", "", "width=800,height=600");
        }
        $scope.openRecipt4 = (id) => {
            $window.open("<?php echo SITE_URL; ?>print/receiving.php?id=" + id + "&detail=true'&largeView=large", "", "width=600,height=900");
        }
        $scope.openRecipt5 = (id) => {
            $window.open("<?php echo SITE_URL; ?>print/deposit.php?id=" + id + "&detail=true'&largeView=large", "", "width=600,height=900");
        }
    });

    app.controller('ModalInstanceCtrl', function($scope, $uibModalInstance, $http, $httpParamSerializerJQLike, parentData) {
        $scope.form = {
            transaction_id: parentData.transaction_id,
            amount: parseFloat(parentData.creditAmount) || parseFloat(parentData.debitAmount)
        }

        $scope.alert = null;

        $scope.closeAlert = function(index) {
            $scope.alert = null;
        };

        $scope.ok = function() {
            $http.post('updateTransaction.php', $httpParamSerializerJQLike($scope.form), {
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded'
                }
            }).then(function(res) {
                if (res.data.success) {
                    $scope.alert = {
                        type: 'success',
                        message: res.data.message
                    }
                } else {
                    $scope.alert = {
                        type: 'danger',
                        message: res.data.message
                    }
                }
                // $uibModalInstance.close($scope.form);
            });
        };

        $scope.cancel = function() {
            $uibModalInstance.dismiss('cancel');
        };
    });
</script>
<script type="text/ng-template" id="addCustomer.html">
    <form ng-submit="ok()">
        <div class="modal-header">
            <h3 class="modal-title" id="modal-title">Add Customer</h3>
        </div>
        <div class="modal-body" id="modal-body">
            <div uib-alert ng-if="alert" ng-class="'alert-'+(alert.type || 'warning')" close="closeAlert()">{{alert.message}}</div>
            <div class="form-group">
                <label for="samount">Transaction Amount [TID: {{form.transaction_id}}]</label>
                <input id="samount" type="text" ng-model="form.amount" class="form-control" placeholder="Amount">
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-default" type="button" ng-click="cancel()">Close</button>
            <button class="btn btn-primary" type="submit">Submit Form</button>
        </div>
    </form>
</script>

<?php

mainFooter();
?>