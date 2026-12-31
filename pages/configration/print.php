<?php
include_once dirname(__FILE__) . '/../../include/settings.php';

// Owner only, and always the shop the owner is currently in.
if (empty($userData['role']) || $userData['role'] !== 'owner' || empty($shop['id'])) {
    header('location: ' . SITE_URL);
    exit;
}

$docs = PrintSettings::docs();
$docKey = !empty($_GET['doc']) && isset($docs[$_GET['doc']]) ? $_GET['doc'] : 'sale_large';
$doc = $docs[$docKey];
$printSettings = new PrintSettings();
$error = '';

function postedText($key, $limit)
{
    $text = isset($_POST[$key]) && is_string($_POST[$key]) ? trim(str_replace("\r", '', $_POST[$key])) : '';
    return mb_substr($text, 0, $limit, 'UTF-8');
}

if (isset($_POST['save']) || isset($_POST['reset'])) {
    try {
        if (isset($_POST['reset'])) {
            $printSettings->save($shop['id'], $docKey, []);
        } else {
            $shown = isset($_POST['show']) && is_array($_POST['show']) ? $_POST['show'] : [];
            $new = [
                'hide' => array_values(array_diff(PrintSettings::switches($doc), $shown)),
                'title' => postedText('title', 60),
                'header_text' => postedText('header_text', 500),
                'footer_text' => postedText('footer_text', 500),
            ];
            $printSettings->save($shop['id'], $docKey, $new);

            // Header & footer copied to the other bills; their columns, totals and title stay.
            if (!empty($_POST['all_bills']) && $doc['group'] == 'Bills') {
                $all = $printSettings->getAll($shop['id']);
                foreach ($docs as $key => $other) {
                    if ($key == $docKey || $other['group'] != 'Bills') {
                        continue;
                    }
                    $settings = isset($all[$key]) ? $all[$key] : [];
                    $shared = array_keys(array_intersect_key($doc['header'] + $doc['footer'], $other['header'] + $other['footer']));
                    $hide = isset($settings['hide']) ? $settings['hide'] : [];
                    $settings['hide'] = array_values(array_merge(array_diff($hide, $shared), array_intersect($new['hide'], $shared)));
                    $settings['header_text'] = $new['header_text'];
                    $settings['footer_text'] = $new['footer_text'];
                    $printSettings->save($shop['id'], $key, $settings);
                }
            }
        }
        header('location: print.php?doc=' . $docKey . '&saved=1');
        exit;
    } catch (PDOException $e) {
        $error = 'Settings could not be saved: ' . $e->getMessage();
    }
}

$all = $printSettings->getAll($shop['id']);
$saved = isset($all[$docKey]) ? $all[$docKey] : [];
if ($error && isset($new)) {
    // keep what was typed
    $saved = ['hide' => $new['hide'], 'title' => $new['title'], 'header_text' => $new['header_text'], 'footer_text' => $new['footer_text']];
}
$saved += ['hide' => [], 'title' => '', 'header_text' => '', 'footer_text' => ''];

$previewFiles = [
    'sale_large' => 'index.php', 'sale_small' => 'index.php', 'return_large' => 'return.php', 'return_small' => 'return.php',
    'purchase' => 'supply.php', 'receiving' => 'receiving.php', 'deposit' => 'deposit.php',
];
$previewUrl = '';
if (isset($previewFiles[$docKey]) && $latestId = $printSettings->latestId($docKey, $shop['id'])) {
    $previewUrl = SITE_URL . 'print/' . $previewFiles[$docKey] . '?id=' . $latestId . '&detail=true' . (strpos($docKey, '_small') ? '' : '&largeView=large');
} elseif ($doc['group'] == 'Ledgers' && $sample = $printSettings->sampleLedger($shop['id'])) {
    $previewUrl = SITE_URL . ($docKey == 'ledger_party'
        ? 'pages/chart-of-accounts/summeryDownload.php?preview=1&t=' . $sample['type'] . '&id=' . $sample['account_id']
        : 'pages/reports/ledger.php?preview=1&type=' . $sample['type'] . '&account_id=' . $sample['account_id']);
}

function h($text)
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

function switchList($parts, $doc, $hide)
{
    foreach ($parts as $key => $label) {
        $locked = in_array($key, $doc['locked']);
        echo '<label class="print-switch"><input type="checkbox" name="show[]" value="' . $key . '"'
            . ($locked || !in_array($key, $hide) ? ' checked' : '') . ($locked ? ' disabled' : '') . '> '
            . h($label) . ($locked ? ' <small class="text-muted">(always shown)</small>' : '') . '</label>';
    }
}

echo mainHeader(['page' => 'print-settings', 'title' => 'Bill & Ledger Settings']);
?>
<style>
    .print-switches { display: flex; flex-wrap: wrap; }
    .print-switch { flex: 0 0 50%; font-weight: normal; padding: 4px 8px 4px 0; margin: 0; cursor: pointer; }
    .print-preview { width: 100%; height: 75vh; border: 1px solid #ddd; background: #fff; }
</style>
<div class="container">
    <h4>Bill &amp; Ledger Settings <small><?php echo h($shop['full_name']); ?></small></h4>
    <?php if ($error) { ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php } ?>
    <?php if (!empty($_GET['saved']) && !$error) { ?><div class="alert alert-success">Saved. New prints will use this layout.</div><?php } ?>
    <div class="row">
        <div class="col-md-3">
            <?php foreach (['Bills', 'Ledgers'] as $group) { ?>
                <h5><strong><?php echo $group; ?></strong></h5>
                <div class="list-group">
                    <?php foreach ($docs as $key => $d) {
                        if ($d['group'] == $group) { ?>
                            <a class="list-group-item <?php echo $key == $docKey ? 'active' : ''; ?>" href="print.php?doc=<?php echo $key; ?>"><?php echo h($d['title']); ?></a>
                    <?php }
                    } ?>
                </div>
            <?php } ?>
        </div>
        <form id="layoutForm" class="col-md-4" method="POST" action="print.php?doc=<?php echo $docKey; ?>">
            <div class="panel panel-default">
                <div class="panel-heading"><strong>Header</strong></div>
                <div class="panel-body">
                    <div class="print-switches"><?php switchList($doc['header'], $doc, $saved['hide']); ?></div>
                    <?php if (isset($doc['header']['title'])) { ?>
                        <div class="form-group" style="margin-top: 10px">
                            <label for="title">Title</label>
                            <input id="title" name="title" maxlength="60" class="form-control" placeholder="Leave empty for the automatic title" value="<?php echo h($saved['title']); ?>">
                        </div>
                    <?php } ?>
                    <div class="form-group" style="margin-top: 10px">
                        <label for="header_text">Header text</label>
                        <textarea id="header_text" name="header_text" dir="auto" rows="2" maxlength="500" class="form-control" placeholder="Extra line under the header, e.g. NTN / bank account"><?php echo h($saved['header_text']); ?></textarea>
                    </div>
                </div>
            </div>
            <div class="panel panel-default">
                <div class="panel-heading"><strong>Columns</strong></div>
                <div class="panel-body print-switches"><?php switchList($doc['columns'], $doc, $saved['hide']); ?></div>
            </div>
            <div class="panel panel-default">
                <div class="panel-heading"><strong>Totals &amp; other lines</strong></div>
                <div class="panel-body print-switches"><?php switchList($doc['totals'], $doc, $saved['hide']); ?></div>
            </div>
            <div class="panel panel-default">
                <div class="panel-heading"><strong>Footer</strong></div>
                <div class="panel-body">
                    <div class="print-switches"><?php switchList($doc['footer'], $doc, $saved['hide']); ?></div>
                    <div class="form-group" style="margin-top: 10px">
                        <label for="footer_text">Footer text</label>
                        <textarea id="footer_text" name="footer_text" dir="auto" rows="3" maxlength="500" class="form-control" placeholder="e.g. Thank you for shopping with us"><?php echo h($saved['footer_text']); ?></textarea>
                    </div>
                </div>
            </div>
            <?php if ($doc['group'] == 'Bills') { ?>
                <label style="font-weight: normal"><input type="checkbox" name="all_bills" value="1"> Use this header &amp; footer on all bills</label>
            <?php } ?>
            <p>
                <button type="submit" name="save" value="1" class="btn btn-primary">Save</button>
                <button type="submit" name="reset" value="1" class="btn btn-default" onclick="return confirm('Go back to the standard layout for this document?')">Reset to standard</button>
            </p>
        </form>
        <div class="col-md-5">
            <?php if ($previewUrl) { ?>
                <h5><strong>Preview</strong> <small><?php echo $doc['group'] == 'Ledgers' ? 'a ledger from this shop' : 'your latest document'; ?>, updates as you make changes</small></h5>
                <p id="previewStatus" class="text-warning" style="display: none">Not saved yet. Press Save to keep these changes.</p>
                <iframe id="preview" class="print-preview" src="<?php echo h($previewUrl); ?>"></iframe>
            <?php } else { ?>
                <p class="text-muted">No document of this type in this shop yet, so there is nothing to preview.</p>
            <?php } ?>
        </div>
    </div>
</div>
<?php if ($previewUrl) { ?>
    <script>
        // Live preview: the document is rendered with the form's unsaved settings.
        (function() {
            var form = document.getElementById('layoutForm');
            var frame = document.getElementById('preview');
            var status = document.getElementById('previewStatus');
            var timer, latest = 0;

            function layout() {
                var hide = [];
                form.querySelectorAll('input[name="show[]"]').forEach(function(box) {
                    if (!box.checked && !box.disabled) hide.push(box.value);
                });
                return {
                    hide: hide,
                    title: form.elements.title ? form.elements.title.value : '',
                    header_text: form.elements.header_text.value,
                    footer_text: form.elements.footer_text.value
                };
            }

            function message(text) {
                status.textContent = text;
                status.style.display = '';
            }

            function refresh() {
                var request = ++latest;
                fetch(frame.getAttribute('src'), {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: new URLSearchParams({ preview_layout: JSON.stringify(layout()) })
                }).then(function(response) {
                    if (!response.ok) throw new Error(response.status);
                    return response.text();
                }).then(function(html) {
                    if (request !== latest) return; // a newer change is on its way
                    var top = frame.contentWindow.scrollY;
                    var doc = frame.contentDocument;
                    doc.open();
                    doc.write(html);
                    doc.close();
                    frame.contentWindow.scrollTo(0, top);
                    message('Not saved yet. Press Save to keep these changes.');
                }).catch(function() {
                    if (request === latest) message('The preview could not be updated. You can still press Save.');
                });
            }

            form.addEventListener('input', function(event) {
                if (event.target.name === 'all_bills') return;
                clearTimeout(timer);
                timer = setTimeout(refresh, event.target.type === 'checkbox' ? 0 : 400);
            });
        })();
    </script>
<?php } ?>
<?php echo mainFooter();
