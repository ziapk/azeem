<?php
include_once dirname(__FILE__) . '/../../include/settings.php';

$ordersObj = new Orders();
$dateLabel = "Sales Returns for ";
$start = $end = $shop['sale_date'];

if (isset($_GET['report'])) {
    $from = $_GET['from'];
    $to = $_GET['to'];
    $dateLabel .= '<strong>' . $from . '</strong> to <strong>' . $to . '</strong>';
    $start = date('Y-m-d', strtotime($from));
    $end = date('Y-m-d', strtotime($to));
} else {
    $dateLabel .= '<strong>' . $shop['sale_date'] . '</strong>';
    $start = $shop['sale_date'];
    $end = $shop['sale_date'];
}
echo mainHeader(['page' => 'sale_returns']);
?>

<div class="container" ng-controller="reportController">
    <form method="GET" ng-submit="getReport()" class="form-group">
        <h4><?php echo $dateLabel; ?></h4>
        <div class="input-group">
            <div class="input-group-btn">
                <input type="text" value="" name="orderId" ng-model="orderId" class="form-control" style="width: 150px" placeholder="Order Number #" />
            </div>
            <input date-range-picker class="form-control date-picker" type="text" ng-model="datePicker.date" options="{ locale: {format: 'DD/MM/YYYY'}}" />
            <div class="input-group-btn" style="width: 20%">
                <input class="form-control" type="text" ng-model="customer_name" placeholder="Customer Name" />
            </div>
            <div class="input-group-btn">
                <input type="submit" value="Submit" name="report" class="btn btn-primary" />
            </div>
            <div class="input-group-btn">
                <a href="<?php echo SITE_URL; ?>pages/orders/adjustment.php" class="btn btn-danger">New Retrun</a>
                <?php if ($userData['role'] === 'manager') { ?>
                    <a href="<?php echo SITE_URL; ?>pages/orders/adjustment.php?LinkForMainShop=1" class="btn btn-danger">Retrun to Main Shop</a>
                <?php } ?>
            </div>
        </div>
    </form>

    <uib-tabset active="activePill">
        <uib-tab select="getReport($event)" index="0" data-tab="mine" heading="My Returns"></uib-tab>
        <uib-tab select="getReport($event)" index="1" data-tab="linked" heading="Link Returns"></uib-tab>
        <?php if ($userData['role'] === 'owner') { ?>
            <uib-tab select="getReport($event)" index="2" data-tab="deleted" heading="Deleted Returns"></uib-tab>
        <?php } ?>
    </uib-tabset>
    <div ng-if="activeValue == 'deleted'" style="margin: 10px 0">
        <a class="btn btn-sm btn-warning" ng-click="toggleAllPending()" href="javascript:void(0)">Select all pending</a>
        <a class="btn btn-sm btn-danger" ng-click="readjustSelected()" ng-disabled="!selectedCount() || readjusting" href="javascript:void(0)">Re-adjust Stock ({{selectedCount()}})</a>
        <small class="text-muted">Rolls back stock of selected deleted returns that were never reversed.</small>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th ng-if="activeValue == 'deleted'"></th>
                    <th>Sr.#</th>
                    <th>Order. #</th>
                    <th>Customer</th>
                    <th>Price</th>
                    <th ng-repeat="mode in modes">{{mode.title}}</th>
                    <th ng-if="activeValue != 'deleted'">Status</th>
                    <th ng-if="activeValue == 'deleted'">Reason</th>
                    <th ng-if="activeValue == 'deleted'">Stock</th>
                    <th>Date/time</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <tr ng-repeat="row in data.records">
                    <td ng-if="activeValue == 'deleted'"><input type="checkbox" ng-model="selected[row.id]" ng-disabled="!row.stock_pending" /></td>
                    <td>{{$index + 1}}</td>
                    <td>{{row.id}}</td>
                    <td>{{row.customer_name || row.full_name}}</td>
                    <td>{{row.price - row.discount}}</td>
                    <td ng-repeat="mode in modes">{{row.prices[mode.id]}}</td>
                    <td ng-if="activeValue != 'deleted'">{{statusArr[row.status].full_name}}</td>
                    <td ng-if="activeValue == 'deleted'">{{row.reason}}</td>
                    <td ng-if="activeValue == 'deleted'">
                        <span ng-if="row.stock_pending" class="label label-danger">Pending: {{row.stock_pending.qty}} qty / {{row.stock_pending.products}} product(s)</span>
                        <span ng-if="!row.stock_pending" class="label label-success">Adjusted</span>
                    </td>
                    <td>{{row.order_date}}</td>
                    <td align="right">
                        <?php if ($userData['role'] === 'owner') { ?><a class="btn btn-xs btn-default" ng-if="row.flag != 99" href="<?php echo SITE_URL; ?>pages/orders/adjustment.php?return={{row.id}}">Edit</a><?php } ?>
                        <?php if ($userData['role'] === 'manager') { ?><a class="btn btn-xs btn-default" ng-if="row.flag == 1" href="<?php echo SITE_URL; ?>pages/orders/adjustment.php?return={{row.id}}">Edit</a><?php } ?>
                        <?php if ($userData['role'] === 'owner') { ?><a class="btn btn-xs btn-danger" ng-if="row.flag != 99" ng-click="deleteRecipt(row.id)" href="javascript:void(0)">Delete</a><?php } ?>
                        <?php if ($userData['role'] === 'owner') { ?><a class="btn btn-xs btn-warning" ng-if="row.flag == 99 && row.stock_pending" ng-click="readjust([row.id])" href="javascript:void(0)">Re-adjust</a><?php } ?>
                        <a class="btn btn-xs btn-default" ng-click="openRecipt(row.id, 'details', 'large')" href="javascript:void(0)">Large View</a>
                    </td>
                </tr>
            </tbody>
            <tfoot>
                <tr>
                    <th colspan="{{(activeValue == 'deleted' ? 10 : 8) + modes.length}}">
                        <table style="text-align: right" width="100%" cellspacing="0" cellpadding="0">
                            <tr>
                                <th style="text-align: right">Number of Orders</th>
                                <th style="text-align: right">{{data.total}}</th>
                            </tr>

                            <tr ng-repeat="(k, d) in data.via">
                                <th style="text-align: right">Pay via {{modeNames[k]}}</th>
                                <th style="text-align: right">{{d | number: 2}}</th>
                            </tr>
                            <tr>
                                <th style="text-align: right">Total Return</th>
                                <th style="text-align: right">{{data.return | number: 2}}</th>
                            </tr>
                        </table>
                    </th>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
<?php
echo mainFooter();
?>
<script type="text/javascript">
    app.controller('reportController', function($scope, $http, $httpParamSerializerJQLike, $window, $document, $uibModal) {
        $scope.datePicker = {
            date: {
                startDate: '<?php echo $shop['sale_date']; ?>',
                endDate: '<?php echo $shop['sale_date']; ?>'
            }
        };

        $scope.orderId = '';
        $scope.customer_name = '';
        $scope.statusArr = <?php echo json_encode($orderStatusArr); ?>;

        $scope.getReport = (form) => {
            const orderType = form?.currentTarget?.parentNode?.getAttribute('data-tab') || $scope.activeValue || 'mine';
            $scope.activeValue = orderType || 'mine';
            console.log(orderType)
            $http.get("<?php echo SITE_URL ?>api/getSaleReturnReport.php", {
                    params: {
                        from: moment($scope.datePicker.date.startDate).format('YYYY-MM-DD'),
                        to: moment($scope.datePicker.date.endDate).format('YYYY-MM-DD'),
                        orderId: $scope.orderId,
                        customer_name: $scope.customer_name,
                        orderType
                    }
                })
                .then(function(response) {
                    $scope.loading = false;
                    if (response.status === 200) {
                        $scope.data = response.data;
                        $scope.selected = {};
                    }
                })
        }

        $scope.getReport();


        $scope.openRecipt = (id, detail, largeView) => {
            if (detail) {
                detail = true
            } else {
                detail = false
            }
            $window.open("<?php echo SITE_URL; ?>print/return.php?id=" + id + "&detail=" + detail + '&largeView=' + largeView, "", (largeView ? "width=600,height=900" : "width=300,height=300"));
        }
        $scope.editRecipt = id => {
            $window.location.assign("<?php echo SITE_URL; ?>pages/recipt/edit.php?id=" + id, '_b');
        }

        $scope.deleteRecipt = function(id) {
            const reason = $window.prompt('Please Write a reason for delete this order')
            if (reason) {
                $http.get('returnDelete.php?id=' + id + '&reason=' + reason).then(function(response) {
                    if (response && response.data && response.data.success) {
                        $scope.getReport();
                    } else {

                    }
                    //$scope.getPublishers(1);
                });
            }
        }

        $scope.selected = {};
        $scope.selectedIds = () => Object.keys($scope.selected).filter(id => $scope.selected[id]);
        $scope.selectedCount = () => $scope.selectedIds().length;

        $scope.toggleAllPending = function() {
            const pending = ($scope.data?.records || []).filter(r => r.stock_pending);
            const allSelected = pending.length && pending.every(r => $scope.selected[r.id]);
            $scope.selected = {};
            if (!allSelected) {
                pending.forEach(r => $scope.selected[r.id] = true);
            }
        }

        $scope.readjustSelected = function() {
            $scope.readjust($scope.selectedIds());
        }

        $scope.readjust = function(ids) {
            if (!ids.length || !$window.confirm('Re-adjust stock for ' + ids.length + ' deleted return order(s)? Returned quantities will be taken back out of stock.')) {
                return;
            }
            $scope.readjusting = true;
            $http.post('returnReadjust.php', { ids }).then(function(response) {
                $scope.readjusting = false;
                if (response?.data?.message) {
                    $window.alert(response.data.message);
                }
                $scope.getReport();
            }, function() {
                $scope.readjusting = false;
            });
        }

        $scope.returnOrder = function(id) {
            $window.location.assign('<?php echo SITE_URL; ?>pages/orders/retrun.php?id=' + id)
        }

        $scope.modeNames = {};
        $scope.modes = [];
        $scope.searchMode = function() {
            return $http.get("<?php echo SITE_URL ?>api/getPaymentModes.php")
                .then(function(response) {
                    $scope.modes = response.data.records;
                    $scope.modes.forEach(p => {
                        $scope.modeNames[p.id] = p.title;
                    })
                    return response.data
                });
        }

        $scope.searchMode();

    });
</script>
<script type="text/javascript">
    $('.datepicker').daterangepicker({
        minDate: moment().subtract(1, 'year'),
        maxDate: moment(),
        parentEl: '.datepicker-parent',
    }, function(start, end, label) {
        $('#from').val(moment(start).format('YYYY-MM-DD'));
        $('#to').val(moment(end).format('YYYY-MM-DD'));

    });
</script>