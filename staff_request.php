<?php
require_once __DIR__ . '/auth.php';
requireRole('staff');

/* =========================================================
   HANDLE FORM SUBMISSION
   Form posts: quantity[product_id] = qty
   Empty qty = product not requested
   ========================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $quantities = $_POST['quantity'] ?? [];
    $reason     = trim($_POST['reason'] ?? '');

    $errors = [];
    $wanted = []; // product_id => qty

    if (!is_array($quantities)) {
        $errors[] = 'Invalid form submission.';
    } else {
        foreach ($quantities as $pid => $rawQty) {
            $pid    = (int)$pid;
            $rawQty = trim((string)$rawQty);
            if ($rawQty === '') continue;

            if ($pid <= 0) {
                $errors[] = 'Invalid product selected.';
                continue;
            }
            if (!is_numeric($rawQty)) {
                $errors[] = "Product #$pid: quantity must be a valid number.";
                continue;
            }
            $qty = (int)$rawQty;
            if ($qty < 1) {
                $errors[] = "Product #$pid: quantity must be at least 1.";
                continue;
            }
            $wanted[$pid] = ($wanted[$pid] ?? 0) + $qty;
        }
    }

    if (!$errors && empty($wanted)) {
        $errors[] = 'Please select at least one product and type the quantity you want.';
    }

    /* Validate stock */
    $productRows = [];
    if (!$errors && $wanted) {
        $ids = array_keys($wanted);
        $in  = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("SELECT * FROM products WHERE id IN ($in)");
        $stmt->execute($ids);
        foreach ($stmt->fetchAll() as $p) {
            $productRows[(int)$p['id']] = $p;
        }
        foreach ($wanted as $pid => $qty) {
            if (!isset($productRows[$pid])) {
                $errors[] = "Product #$pid was not found.";
            } elseif ($qty > (int)$productRows[$pid]['quantity']) {
                $errors[] = "{$productRows[$pid]['name']}: requested $qty exceeds available stock ({$productRows[$pid]['quantity']} {$productRows[$pid]['unit']}).";
            }
        }
    }

    if ($errors) {
        foreach ($errors as $err) flash('error', $err);
        $_SESSION['old_request_qty']    = $quantities;
        $_SESSION['old_request_reason'] = $reason;
        redirect('staff_request.php');
    }

    try {
        $pdo->beginTransaction();

        $pdo->prepare("INSERT INTO requests (staff_id, reason, status) VALUES (?, ?, 'pending')")
            ->execute([$currentUser['id'], $reason]);
        $reqId = (int)$pdo->lastInsertId();

        $insItem = $pdo->prepare("INSERT INTO request_items (request_id, product_id, quantity) VALUES (?, ?, ?)");
        $summaryParts = [];

        foreach ($wanted as $pid => $qty) {
            $insItem->execute([$reqId, $pid, $qty]);
            $summaryParts[] = "{$productRows[$pid]['name']} x$qty {$productRows[$pid]['unit']}";
        }

        $pdo->commit();

        $summary = implode(', ', $summaryParts);
        notifyManagers($pdo, "New request #$reqId from {$currentUser['full_name']}: $summary");
        notifyAdmins($pdo, "New request #$reqId from {$currentUser['full_name']} ({$currentUser['department']}): $summary");

        flash('success', "Request #$reqId submitted successfully with " . count($wanted) . " item(s) and sent to Stock Manager.");
    } catch (Exception $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('error', 'Could not save request: ' . $ex->getMessage());
    }

    redirect('staff_request.php');
}

/* =========================================================
   LOAD PRODUCTS GROUPED BY CATEGORY
   ========================================================= */
$allProducts = $pdo->query("SELECT * FROM products WHERE quantity > 0 ORDER BY category, name")->fetchAll();

$grouped = [];
foreach ($allProducts as $p) {
    $cat = trim((string)($p['category'] ?? ''));
    if ($cat === '') $cat = 'Uncategorized';
    $grouped[$cat][] = $p;
}

$oldQty    = $_SESSION['old_request_qty'] ?? [];
$oldReason = $_SESSION['old_request_reason'] ?? '';
unset($_SESSION['old_request_qty'], $_SESSION['old_request_reason']);
if (!is_array($oldQty)) $oldQty = [];

/* Determine which category should be auto-selected after an error */
$autoCat = '';
if ($oldQty) {
    foreach ($grouped as $cat => $items) {
        foreach ($items as $p) {
            $pid = (int)$p['id'];
            if (!empty($oldQty[$pid]) || !empty($oldQty[(string)$pid])) {
                $autoCat = $cat;
                break 2;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>New Request — StockHub</title>
<?= pageCss() ?>
<style>
  /* ---------- STEP LAYOUT ---------- */
  .step-box {
    margin-bottom: 20px;
  }
  .step-label {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-size: 13px;
    font-weight: 700;
    color: #2a5298;
    text-transform: uppercase;
    letter-spacing: .6px;
    margin-bottom: 10px;
  }
  .step-num {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 22px;
    height: 22px;
    background: #2a5298;
    color: #fff;
    border-radius: 50%;
    font-size: 12px;
  }

  /* ---------- CATEGORY DROPDOWN ---------- */
  .cat-select-wrap {
    position: relative;
  }
  .cat-select {
    width: 100%;
    padding: 14px 16px;
    font-size: 15px;
    font-weight: 600;
    color: #1e293b;
    background: #fff;
    border: 2px solid #cbd5e1;
    border-radius: 10px;
    cursor: pointer;
    appearance: none;
    -webkit-appearance: none;
    background-image: url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='14' height='14' viewBox='0 0 24 24' fill='none' stroke='%232a5298' stroke-width='3' stroke-linecap='round' stroke-linejoin='round'><polyline points='6 9 12 15 18 9'></polyline></svg>");
    background-repeat: no-repeat;
    background-position: right 16px center;
    padding-right: 44px;
    transition: .2s;
  }
  .cat-select:hover {
    border-color: #2a5298;
  }
  .cat-select:focus {
    outline: none;
    border-color: #2a5298;
    box-shadow: 0 0 0 3px rgba(42,82,152,.12);
  }

  /* ---------- EMPTY / PLACEHOLDER ---------- */
  .placeholder-box {
    background: #f8fafc;
    border: 2px dashed #cbd5e1;
    border-radius: 10px;
    padding: 30px 20px;
    text-align: center;
    color: #94a3b8;
    font-size: 14px;
  }

  /* ---------- PRODUCT ROWS ---------- */
  .cat-panel { display: none; }
  .cat-panel.active { display: block; }

  .product-row {
    display: grid;
    grid-template-columns: 1fr 150px;
    gap: 14px;
    align-items: center;
    padding: 14px 16px;
    background: #fff;
    border: 1.5px solid #e2e8f0;
    border-radius: 10px;
    margin-bottom: 10px;
    transition: .2s;
  }
  .product-row.selected {
    border-color: #10b981;
    background: #ecfdf5;
    box-shadow: 0 0 0 3px rgba(16,185,129,.12);
  }
  .product-name {
    font-weight: 700;
    color: #1e293b;
    font-size: 14px;
    margin-bottom: 4px;
  }
  .product-stock {
    font-size: 12px;
    color: #64748b;
  }
  .product-stock strong.ok  { color: #059669; }
  .product-stock strong.low { color: #dc2626; }

  .qty-wrap {
    display: flex;
    flex-direction: column;
    gap: 4px;
  }
  .qty-wrap label {
    font-size: 11px;
    color: #64748b;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: .4px;
  }
  .qty-input {
    width: 100%;
    padding: 10px 12px;
    border: 1.5px solid #cbd5e1;
    border-radius: 8px;
    font-size: 14px;
    text-align: center;
    font-weight: 600;
    color: #1e293b;
  }
  .qty-input:focus {
    outline: none;
    border-color: #2a5298;
    box-shadow: 0 0 0 3px rgba(42,82,152,.12);
  }
  .qty-input.invalid {
    border-color: #ef4444;
    background: #fef2f2;
  }
  .qty-help {
    font-size: 11px;
    color: #94a3b8;
    text-align: center;
  }

  /* ---------- SELECTED ITEMS CART ---------- */
  .summary-box {
    background: #f1f5f9;
    border: 2px solid #cbd5e1;
    border-radius: 10px;
    padding: 16px 18px;
    margin-bottom: 18px;
  }
  .summary-box.has-items {
    background: #ecfdf5;
    border-color: #10b981;
  }
  .summary-box h3 {
    font-size: 14px;
    color: #1e293b;
    margin-bottom: 12px;
    display: flex;
    justify-content: space-between;
    align-items: center;
  }
  .item-count-badge {
    background: #10b981;
    color: #fff;
    padding: 2px 10px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 700;
  }
  .summary-empty {
    color: #94a3b8;
    font-size: 13px;
    text-align: center;
    padding: 6px 0;
  }
  .summary-list {
    list-style: none;
    margin: 0;
    padding: 0;
  }
  .summary-list li {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 8px 0;
    border-bottom: 1px dashed #cbd5e1;
    font-size: 13px;
  }
  .summary-list li:last-child { border-bottom: none; }
  .summary-list .item-name { font-weight: 600; color: #1e293b; }
  .summary-list .item-qty {
    background: #fff;
    padding: 3px 10px;
    border-radius: 20px;
    font-weight: 700;
    color: #059669;
    font-size: 13px;
    border: 1px solid #d1fae5;
  }
  .summary-list .remove-btn {
    background: none;
    border: none;
    color: #ef4444;
    font-weight: 700;
    cursor: pointer;
    font-size: 16px;
    padding: 0 6px;
    line-height: 1;
  }
  .summary-list .remove-btn:hover { color: #b91c1c; }
  .summary-list .item-right {
    display: flex;
    align-items: center;
    gap: 8px;
  }

  @media (max-width: 640px) {
    .product-row { grid-template-columns: 1fr; }
  }
</style>
</head>
<body>
<div class="layout">
  <?php renderSidebar($currentUser); ?>
  <main class="main">
    <div class="topbar">
      <h1>New Stock Request</h1>
      <div class="user-chip">👤 <?= e($currentUser['full_name']) ?> · <?= e($currentUser['department'] ?? '—') ?></div>
    </div>

    <?php if ($m = flash('success')): ?>
      <div class="alert alert-success">✅ <?= e($m) ?></div>
    <?php endif; ?>

    <?php while ($m = flash('error')): ?>
      <div class="alert alert-error">⚠️ <?= e($m) ?></div>
    <?php endwhile; ?>

    <div class="panel">
      <h2>Create Stock Request</h2>

      <?php if (!$grouped): ?>
        <div class="alert alert-info">No products are currently available in stock.</div>
      <?php else: ?>

      <form method="POST" autocomplete="off" id="requestForm">

        <!-- STEP 1: Select category -->
        <div class="step-box">
          <div class="step-label">
            <span class="step-num">1</span> Select a Category
          </div>
          <div class="cat-select-wrap">
            <select id="categorySelect" class="cat-select">
              <option value="">— Choose a category —</option>
              <?php foreach ($grouped as $cat => $items): ?>
                <option value="<?= e($cat) ?>" <?= ($autoCat === $cat ? 'selected' : '') ?>>
                  <?= e($cat) ?> — <?= count($items) ?> product<?= count($items) === 1 ? '' : 's' ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <!-- STEP 2: Products of selected category -->
        <div class="step-box" id="productStep">
          <div class="step-label">
            <span class="step-num">2</span> Choose Products &amp; Quantities
          </div>

          <div id="noCategoryMsg" class="placeholder-box">
            ⬆️ Select a category above to see its products here.
          </div>

          <?php foreach ($grouped as $cat => $items): ?>
            <div class="cat-panel" data-cat="<?= e($cat) ?>">
              <?php foreach ($items as $p):
                $pid      = (int)$p['id'];
                $stock    = (int)$p['quantity'];
                $unit     = $p['unit'] ?: 'pcs';
                $savedVal = $oldQty[$pid] ?? ($oldQty[(string)$pid] ?? '');
                $low      = isLowStock($stock, (int)$p['initial_quantity']);
              ?>
                <div class="product-row <?= $savedVal !== '' ? 'selected' : '' ?>" data-pid="<?= $pid ?>">
                  <div>
                    <div class="product-name"><?= e($p['name']) ?></div>
                    <div class="product-stock">
                      Available stock:
                      <strong class="<?= $low ? 'low' : 'ok' ?>">
                        <?= $stock ?> <?= e($unit) ?>
                      </strong>
                      <?php if ($low): ?>
                        <span class="badge badge-rejected" style="margin-left:6px">LOW</span>
                      <?php endif; ?>
                    </div>
                  </div>

                  <div class="qty-wrap">
                    <label>Quantity</label>
                    <input type="number"
                           name="quantity[<?= $pid ?>]"
                           class="qty-input"
                           min="1"
                           max="<?= $stock ?>"
                           step="1"
                           placeholder="0"
                           value="<?= e($savedVal) ?>"
                           data-pid="<?= $pid ?>"
                           data-name="<?= e($p['name']) ?>"
                           data-unit="<?= e($unit) ?>"
                           data-stock="<?= $stock ?>">
                    <div class="qty-help">Max <?= $stock ?> <?= e($unit) ?></div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endforeach; ?>
        </div>

        <!-- STEP 3: Selected items cart -->
        <div class="step-box">
          <div class="step-label">
            <span class="step-num">3</span> Review Your Selected Items
          </div>
          <div class="summary-box" id="summaryBox">
            <h3>
              🛒 Selected Items
              <span class="item-count-badge" id="itemCountBadge">0</span>
            </h3>
            <div id="summaryContent" class="summary-empty">
              No items selected yet. Choose a category above and enter quantities.
            </div>
          </div>
        </div>

        <div class="form-group">
          <label>Reason / Note (optional)</label>
          <textarea name="reason" rows="3" placeholder="Explain why you need these items..."><?= e($oldReason) ?></textarea>
        </div>

        <button type="submit" class="btn btn-success" id="submitBtn">✅ Send Request</button>
      </form>

      <script>
      (function () {
        /* -------- DOM refs -------- */
        const catSelect    = document.getElementById('categorySelect');
        const panels       = document.querySelectorAll('.cat-panel');
        const noCatMsg     = document.getElementById('noCategoryMsg');
        const qtyInputs    = document.querySelectorAll('.qty-input');
        const summaryBox   = document.getElementById('summaryBox');
        const summaryCont  = document.getElementById('summaryContent');
        const countBadge   = document.getElementById('itemCountBadge');
        const form         = document.getElementById('requestForm');

        /* -------- Show products for the selected category -------- */
        function showCategory() {
          const chosen = catSelect.value;
          panels.forEach(p => p.classList.remove('active'));

          if (!chosen) {
            noCatMsg.style.display = 'block';
            return;
          }
          noCatMsg.style.display = 'none';

          let found = false;
          panels.forEach(p => {
            if (p.getAttribute('data-cat') === chosen) {
              p.classList.add('active');
              found = true;
            }
          });

          if (!found) {
            noCatMsg.style.display = 'block';
            noCatMsg.textContent = '⚠️ No products available in this category.';
          }
        }

        /* -------- Live summary of selected items -------- */
        function refreshSummary() {
          const items = [];

          qtyInputs.forEach(inp => {
            const raw   = inp.value.trim();
            const row   = inp.closest('.product-row');
            const stock = parseInt(inp.getAttribute('data-stock') || '0', 10);

            inp.classList.remove('invalid');
            row.classList.remove('selected');

            if (raw === '' || isNaN(raw)) return;

            const qty = parseInt(raw, 10);
            if (qty < 1) return;

            row.classList.add('selected');

            if (qty > stock) {
              inp.classList.add('invalid');
            }

            items.push({
              pid:   inp.getAttribute('data-pid'),
              name:  inp.getAttribute('data-name'),
              unit:  inp.getAttribute('data-unit'),
              qty:   qty,
              stock: stock,
              over:  qty > stock
            });
          });

          countBadge.textContent = items.length;

          if (items.length === 0) {
            summaryBox.classList.remove('has-items');
            summaryCont.className = 'summary-empty';
            summaryCont.innerHTML = 'No items selected yet. Choose a category above and enter quantities.';
            return;
          }

          summaryBox.classList.add('has-items');
          summaryCont.className = '';

          let html = '<ul class="summary-list">';
          items.forEach(it => {
            html += '<li>';
            html += '  <span class="item-name">' + it.name + '</span>';
            html += '  <span class="item-right">';
            html += '    <span class="item-qty">' + it.qty + ' ' + it.unit +
                    (it.over ? ' ⚠️' : '') + '</span>';
            html += '    <button type="button" class="remove-btn" data-remove="' + it.pid + '" title="Remove">×</button>';
            html += '  </span>';
            html += '</li>';
          });
          html += '</ul>';
          summaryCont.innerHTML = html;

          /* Bind remove buttons */
          summaryCont.querySelectorAll('[data-remove]').forEach(btn => {
            btn.addEventListener('click', () => {
              const pid = btn.getAttribute('data-remove');
              const inp = form.querySelector('input.qty-input[data-pid="' + pid + '"]');
              if (inp) { inp.value = ''; refreshSummary(); }
            });
          });
        }

        /* -------- Event listeners -------- */
        catSelect.addEventListener('change', showCategory);

        qtyInputs.forEach(inp => {
          inp.addEventListener('input', function () {
            const stock = parseInt(inp.getAttribute('data-stock') || '0', 10);
            if (inp.value !== '' && parseInt(inp.value, 10) > stock) {
              inp.value = stock;
            }
            refreshSummary();
          });
          inp.addEventListener('change', refreshSummary);
        });

        /* -------- Validate before submit -------- */
        form.addEventListener('submit', function (e) {
          let selected = 0;
          let error = false;

          qtyInputs.forEach(inp => {
            const raw = inp.value.trim();
            if (raw === '') return;

            const stock = parseInt(inp.getAttribute('data-stock') || '0', 10);
            const qty   = parseInt(raw, 10);

            if (isNaN(qty) || qty < 1) {
              e.preventDefault();
              inp.classList.add('invalid');
              inp.focus();
              alert('Please enter a valid quantity (minimum 1) for ' + inp.getAttribute('data-name'));
              error = true;
              return;
            }
            if (qty > stock) {
              e.preventDefault();
              inp.classList.add('invalid');
              inp.focus();
              alert(inp.getAttribute('data-name') + ': quantity exceeds available stock (' + stock + ')');
              error = true;
              return;
            }
            selected++;
          });

          if (error) return;

          if (selected === 0) {
            e.preventDefault();
            alert('Please select at least one product and type the quantity you want.');
            return false;
          }
        });

        /* -------- Auto-open category after error (if any preselected) -------- */
        showCategory();
        refreshSummary();
      })();
      </script>

      <?php endif; ?>
    </div>
  </main>
</div>
</body>
</html>