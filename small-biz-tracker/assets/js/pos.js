/* Small Biz Tracker - POS logic. Totals shown here are for convenience;
   the server recalculates everything from the database when the sale is confirmed. */
(function () {
  var cfg = window.POS_CONFIG;
  var cart = {};                       // id -> {id, name, price, stock, qty}
  var $ = function (id) { return document.getElementById(id); };
  var peso = function (n) { return '₱' + Number(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
  var esc = function (s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; };

  function total() {
    var t = 0;
    Object.keys(cart).forEach(function (k) { t += Math.round(cart[k].price * 100) * cart[k].qty; });
    return t / 100;
  }

  function showMsg(text, cls) { $('posMsg').className = 'small mt-2 ' + (cls || ''); $('posMsg').textContent = text || ''; }

  function render() {
    var ids = Object.keys(cart), body = $('cartBody');
    if (!ids.length) {
      body.innerHTML = '<tr><td colspan="4" class="text-center text-muted py-4">Tap a product to add it.</td></tr>';
    } else {
      body.innerHTML = ids.map(function (k) {
        var c = cart[k];
        return '<tr><td class="small">' + esc(c.name) + '<div class="text-muted">' + peso(c.price) + '</div></td>' +
          '<td><div class="input-group input-group-sm flex-nowrap">' +
          '<button class="btn btn-outline-secondary" data-act="dec" data-id="' + c.id + '" type="button">&minus;</button>' +
          '<input class="form-control text-center px-1" type="number" min="1" max="' + c.stock + '" value="' + c.qty + '" data-act="set" data-id="' + c.id + '">' +
          '<button class="btn btn-outline-secondary" data-act="inc" data-id="' + c.id + '" type="button">+</button></div></td>' +
          '<td class="text-end">' + peso(c.price * c.qty) + '</td>' +
          '<td><button class="btn btn-sm text-danger" data-act="del" data-id="' + c.id + '" type="button"><i class="bi bi-x-lg"></i></button></td></tr>';
      }).join('');
    }
    var t = total();
    $('cartTotal').textContent = peso(t);
    // quick cash buttons
    var opts = [];
    if (t > 0) {
      opts.push(t);
      [20, 50, 100, 200, 500, 1000].forEach(function (d) { if (d >= t && opts.indexOf(d) === -1) opts.push(d); });
      var up = Math.ceil(t / 100) * 100; if (opts.indexOf(up) === -1) opts.push(up);
    }
    $('quickCash').innerHTML = opts.slice(0, 5).map(function (v, i) {
      return '<button type="button" class="btn btn-sm btn-outline-success" data-cash="' + v + '">' + (i === 0 ? 'Exact ' : '') + peso(v) + '</button>';
    }).join('');
    updateChange();
  }

  function updateChange() {
    var t = total(), r = parseFloat($('received').value);
    var credit = $('creditSale').checked, paid = !isNaN(r) ? r : 0;
    var ok = Object.keys(cart).length > 0 && (credit ? paid >= 0 && paid < t && $('customerName').value.trim() !== '' : !isNaN(r) && r + 0.001 >= t);
    $('changeAmt').textContent = peso(!credit && ok ? Math.max(0, r - t) : 0);
    $('confirmBtn').disabled = !ok;
    if (credit && paid >= t) showMsg('This sale is fully paid. Turn off utang tracking.', 'text-danger');
    else if (credit && !$('customerName').value.trim()) showMsg('Enter the customer name to record the balance.', 'text-danger');
    else if (!credit && Object.keys(cart).length && !isNaN(r) && r + 0.001 < t) showMsg('Amount received is less than the total.', 'text-danger');
    else if (!$('posMsg').getAttribute('data-sticky')) showMsg('');
  }

  function add(tile) {
    var id = tile.dataset.id;
    if (!cart[id]) cart[id] = { id: id, name: tile.dataset.name, price: parseFloat(tile.dataset.price), stock: parseInt(tile.dataset.stock, 10), qty: 0 };
    if (cart[id].qty >= cart[id].stock) { showMsg('Only ' + cart[id].stock + ' in stock for ' + cart[id].name + '.', 'text-danger'); return; }
    cart[id].qty++; showMsg(''); render();
  }

  $('posGrid').addEventListener('click', function (e) { var t = e.target.closest('.pos-tile'); if (t && !t.disabled) add(t); });

  $('cartBody').addEventListener('click', function (e) {
    var b = e.target.closest('button[data-act]'); if (!b) return;
    var c = cart[b.dataset.id]; if (!c) return;
    if (b.dataset.act === 'inc') { if (c.qty < c.stock) c.qty++; else showMsg('Only ' + c.stock + ' in stock.', 'text-danger'); }
    if (b.dataset.act === 'dec') { c.qty--; if (c.qty <= 0) delete cart[c.id]; }
    if (b.dataset.act === 'del') delete cart[c.id];
    render();
  });
  $('cartBody').addEventListener('change', function (e) {
    var i = e.target; if (i.dataset.act !== 'set') return;
    var c = cart[i.dataset.id], v = parseInt(i.value, 10);
    if (isNaN(v) || v <= 0) delete cart[c.id];
    else if (v > c.stock) { c.qty = c.stock; showMsg('Only ' + c.stock + ' in stock for ' + c.name + '.', 'text-danger'); }
    else c.qty = v;
    render();
  });

  $('quickCash').addEventListener('click', function (e) { var b = e.target.closest('[data-cash]'); if (b) { $('received').value = parseFloat(b.dataset.cash).toFixed(2); updateChange(); } });
  $('received').addEventListener('input', updateChange);
  $('creditSale').addEventListener('change', function () { $('creditFields').classList.toggle('d-none', !this.checked); updateChange(); });
  $('customerName').addEventListener('input', updateChange);
  $('clearCart').addEventListener('click', function () { if (Object.keys(cart).length && !confirm('Clear the current sale?')) return; cart = {}; $('received').value = ''; render(); });

  function filter() {
    var q = $('posSearch').value.trim().toLowerCase(), cat = $('posCat').value, shown = 0;
    document.querySelectorAll('.pos-item').forEach(function (el) {
      var show = (!q || el.dataset.name.indexOf(q) !== -1) && (cat === '0' || el.dataset.cat === cat);
      el.classList.toggle('d-none', !show); if (show) shown++;
    });
    $('posNone').classList.toggle('d-none', shown > 0);
  }
  $('posSearch').addEventListener('input', filter);
  $('posCat').addEventListener('change', filter);

  $('confirmBtn').addEventListener('click', function () {
    var btn = this, items = Object.keys(cart).map(function (k) { return { id: parseInt(k, 10), qty: cart[k].qty }; });
    if (!confirm('Confirm this sale for ' + peso(total()) + '?')) return;
    btn.disabled = true; btn.textContent = 'Saving...';
    fetch(cfg.api, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': cfg.csrf },
      body: JSON.stringify({ items: items, received: parseFloat($('received').value) || 0, credit: $('creditSale').checked, customer_name: $('customerName').value.trim(), customer_contact: $('customerContact').value.trim() })
    }).then(function (r) { return r.json().catch(function () { return { ok: false, error: 'Unexpected server response.' }; }); })
      .then(function (d) {
        if (d.ok) { window.location.href = cfg.receipt + d.sale_id + '&new=1'; }
        else { btn.innerHTML = '<i class="bi bi-check2-circle"></i> Confirm sale'; showMsg(d.error, 'text-danger'); updateChange(); }
      }).catch(function () { btn.innerHTML = '<i class="bi bi-check2-circle"></i> Confirm sale'; showMsg('Network error. The sale was not saved.', 'text-danger'); updateChange(); });
  });

  render();
})();
