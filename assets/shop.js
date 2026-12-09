// Native lodge shop — renders the Fourthwall store on shop.html at page
// load, from the Fourthwall Storefront API. Product data is NEVER
// hard-coded here or in the page: names, images, variants, and prices all
// come from the API at runtime, so when the store changes, this page
// follows on its own.
//
// How it works:
//   - Config: the shop section of site.config.json (apiBase,
//     storefrontToken, domain, currency, collection). The storefront
//     token is Fourthwall's public client-side token — it is designed to
//     be embedded in browser code and passed as a query parameter; it
//     grants no admin access to the store. See README.md ("Lodge Shop").
//   - Products: GET {apiBase}/collections/{collection}/products
//     (paginated, page=0,1,… until paging.hasNextPage is false).
//   - Cart: created through the API on the first add; the cart id is
//     kept in localStorage ("lodge.cartId") so the cart survives
//     page loads. Add = POST /carts/{id}/add, remove-line =
//     POST /carts/{id}/remove (the API removes the whole line; a
//     quantity change is remove + re-add at the new quantity).
//   - Checkout: a browser redirect to the Fourthwall-hosted checkout
//     for the cart — payment, printing, and shipping stay with
//     Fourthwall; this page never sees card details.
//   - Failure: if the config or the API cannot be reached, the static
//     fallback inside #shop-products (a link to the Fourthwall store)
//     stays visible and the cart panel stays hidden. The shop degrades
//     to the old link-out page, never to a broken empty page.
(function(){
  var grid = document.getElementById('shop-products');
  if(!grid) return;
  var cartCard = document.getElementById('shop-cart');
  var cartLines = document.getElementById('shop-cart-lines');
  var cartTotal = document.getElementById('shop-cart-total');
  var cartStatus = document.getElementById('shop-cart-status');
  var checkoutBtn = document.getElementById('shop-checkout');

  var scriptSrc = (document.currentScript && document.currentScript.src) || '';
  var rootUrl = scriptSrc.replace(/assets\/shop\.js(?:[?#].*)?$/, '') || new URL('./', document.baseURI).href;

  var LS_KEY = 'lodge.cartId';
  var cfg = null;          // shop section of site.config.json
  var products = [];       // API product objects, in API order
  var cart = null;         // API cart object { id, items: [{variant, quantity}] }
  var cartBusy = false;

  function money(v, currency){
    var n = Number(v);
    if(!isFinite(n)) return '';
    return '$' + n.toFixed(2) + (currency && currency !== 'USD' ? ' ' + currency : '');
  }
  function api(path, opts){
    var sep = path.indexOf('?') === -1 ? '?' : '&';
    var url = cfg.apiBase + path + sep + 'storefront_token=' + encodeURIComponent(cfg.storefrontToken);
    return fetch(url, opts).then(function(r){
      if(!r.ok) throw new Error('API ' + r.status);
      return r.status === 204 ? null : r.json();
    });
  }
  function post(path, body){
    return api(path, {
      method: 'POST',
      headers: {'Content-Type': 'application/json'},
      body: JSON.stringify(body)
    });
  }

  // ---------------- products ----------------

  function fetchAllProducts(){
    var all = [];
    function page(n){
      return api('/collections/' + encodeURIComponent(cfg.collection) + '/products?page=' + n)
        .then(function(d){
          (d.results || []).forEach(function(p){ all.push(p); });
          if(d.paging && d.paging.hasNextPage) return page(n + 1);
          return all;
        });
    }
    return page(0);
  }

  function dimsOf(product){
    // Ordered attribute dimensions across the product's variants,
    // e.g. ['color', 'size']; 'description' is a label, not a dimension.
    var dims = [];
    product.variants.forEach(function(v){
      Object.keys(v.attributes || {}).forEach(function(k){
        if(k !== 'description' && dims.indexOf(k) === -1) dims.push(k);
      });
    });
    return dims;
  }
  function dimValues(product, dim){
    var seen = [], out = [];
    product.variants.forEach(function(v){
      var a = (v.attributes || {})[dim];
      var name = a && a.name;
      if(name && seen.indexOf(name) === -1){ seen.push(name); out.push(name); }
    });
    return out;
  }
  function findVariant(product, choice){
    return product.variants.filter(function(v){
      return Object.keys(choice).every(function(dim){
        var a = (v.attributes || {})[dim];
        return a && a.name === choice[dim];
      });
    })[0] || null;
  }
  function variantAvailable(v){
    var s = v.stock || {};
    if(s.type === 'OUT_OF_STOCK') return false;
    if(typeof s.available === 'number' && s.available <= 0) return false;
    return true;
  }
  function priceRange(product){
    var vals = product.variants.map(function(v){ return Number(v.unitPrice.value); });
    var lo = Math.min.apply(null, vals), hi = Math.max.apply(null, vals);
    var cur = product.variants[0].unitPrice.currency;
    return lo === hi ? money(lo, cur) : money(lo, cur) + ' – ' + money(hi, cur);
  }

  function buildCard(product){
    var card = document.createElement('article');
    card.className = 'card shop-card';

    var img = document.createElement('img');
    img.className = 'shop-img';
    var firstImg = (product.images && product.images[0]) || null;
    if(firstImg) img.src = firstImg.url;
    img.alt = product.name;
    img.loading = 'lazy';
    card.appendChild(img);

    var h = document.createElement('h3');
    h.textContent = cfg && cfg.namePrefix ? product.name.replace(cfg.namePrefix, '') : product.name;
    card.appendChild(h);

    var price = document.createElement('p');
    price.className = 'shop-price';
    card.appendChild(price);

    var dims = dimsOf(product);
    var choice = {};
    var selects = {};
    var qtyId = 'qty-' + product.slug;

    dims.forEach(function(dim){
      var label = document.createElement('label');
      label.className = 'shop-field';
      var span = document.createElement('span');
      span.textContent = dim.charAt(0).toUpperCase() + dim.slice(1);
      label.appendChild(span);
      var sel = document.createElement('select');
      sel.setAttribute('aria-label', product.name + ' — ' + dim);
      label.appendChild(sel);
      card.appendChild(label);
      selects[dim] = sel;
    });

    var qtyLabel = document.createElement('label');
    qtyLabel.className = 'shop-field';
    var qtySpan = document.createElement('span');
    qtySpan.textContent = 'Quantity';
    qtyLabel.appendChild(qtySpan);
    var qty = document.createElement('input');
    qty.type = 'number'; qty.min = '1'; qty.max = '99'; qty.value = '1';
    qty.id = qtyId;
    qty.setAttribute('aria-label', product.name + ' — quantity');
    qtyLabel.appendChild(qty);
    card.appendChild(qtyLabel);

    var add = document.createElement('button');
    add.type = 'button';
    add.className = 'btn shop-add';
    add.textContent = 'Add to Cart';
    card.appendChild(add);

    var msg = document.createElement('p');
    msg.className = 'small shop-msg';
    msg.setAttribute('role', 'status');
    card.appendChild(msg);

    function refreshSizes(keepSize){
      var sizeSel = selects.size;
      if(!sizeSel) return;
      var prev = keepSize ? sizeSel.value : null;
      var sizes = dimValues(product, 'size').filter(function(sz){
        var probe = Object.assign({}, choice, {size: sz});
        var v = findVariant(product, probe);
        return v && variantAvailable(v);
      });
      sizeSel.innerHTML = '';
      sizes.forEach(function(sz){
        var o = document.createElement('option');
        o.value = sz; o.textContent = sz;
        sizeSel.appendChild(o);
      });
      if(prev && sizes.indexOf(prev) !== -1) sizeSel.value = prev;
      choice.size = sizeSel.value;
    }
    function refresh(){
      dims.forEach(function(dim){ choice[dim] = selects[dim].value; });
      refreshSizes(true);
      dims.forEach(function(dim){ choice[dim] = selects[dim].value; });
      var v = findVariant(product, choice);
      if(v){
        price.textContent = money(v.unitPrice.value, v.unitPrice.currency);
        add.disabled = !variantAvailable(v);
        // Show the chosen color's own product photo when the API has one.
        var vImg = (v.images && v.images[0]) || null;
        if(vImg) img.src = vImg.url;
      } else {
        price.textContent = priceRange(product);
        add.disabled = true;
      }
      return v;
    }
    dims.forEach(function(dim){
      var sel = selects[dim];
      dimValues(product, dim).forEach(function(val){
        var o = document.createElement('option');
        o.value = val; o.textContent = val;
        sel.appendChild(o);
      });
      sel.addEventListener('change', refresh);
    });
    // Default to the first variant's options.
    var first = product.variants[0];
    dims.forEach(function(dim){
      var a = (first.attributes || {})[dim];
      if(a && a.name) selects[dim].value = a.name;
    });
    refresh();

    add.addEventListener('click', function(){
      var v = refresh();
      if(!v) return;
      var n = Math.max(1, Math.min(99, parseInt(qty.value, 10) || 1));
      add.disabled = true;
      msg.textContent = 'Adding…';
      addToCart(v.id, n).then(function(){
        msg.textContent = 'Added to your cart.';
        add.disabled = false;
      }).catch(function(){
        msg.textContent = 'That did not go through — please try again.';
        add.disabled = false;
      });
    });

    return card;
  }

  function renderProducts(){
    grid.innerHTML = '';
    grid.classList.add('shop-grid');
    products.forEach(function(p){ grid.appendChild(buildCard(p)); });
    // Keep the hero's "N products are live" line truthful at runtime.
    document.querySelectorAll('[data-config="shopProductCount"]').forEach(function(el){
      el.textContent = String(products.length);
    });
  }

  // ---------------- cart ----------------

  function cartId(){ try{ return localStorage.getItem(LS_KEY); }catch(e){ return null; } }
  function saveCartId(id){
    try{
      if(id) localStorage.setItem(LS_KEY, id);
      else localStorage.removeItem(LS_KEY);
    }catch(e){ /* storage unavailable — cart still works for this page view */ }
  }
  function loadCart(){
    var id = cartId();
    if(!id){ cart = null; renderCart(); return Promise.resolve(); }
    return api('/carts/' + encodeURIComponent(id)).then(function(d){
      cart = d; renderCart();
    }).catch(function(){
      saveCartId(null); cart = null; renderCart();
    });
  }
  function addToCart(variantId, qty){
    var item = {variantId: variantId, quantity: qty};
    var id = cartId();
    var p = id
      ? post('/carts/' + encodeURIComponent(id) + '/add', {items: [item]})
      : post('/carts', {items: [item]});
    return p.then(function(d){
      cart = d; saveCartId(d.id); renderCart();
    }).catch(function(err){
      // A stored cart id the API no longer knows: start a fresh cart once.
      if(id){
        saveCartId(null); cart = null;
        return post('/carts', {items: [item]}).then(function(d){
          cart = d; saveCartId(d.id); renderCart();
        });
      }
      throw err;
    });
  }
  function removeLine(variantId, qty){
    var id = cartId();
    if(!id) return Promise.resolve();
    return post('/carts/' + encodeURIComponent(id) + '/remove',
      {items: [{variantId: variantId, quantity: qty}]})
      .then(function(d){ cart = d; renderCart(); });
  }
  function setLineQty(variantId, lineQty, newQty){
    // The API removes whole lines only, so a quantity change is a
    // remove followed by a re-add at the new quantity.
    return removeLine(variantId, lineQty).then(function(){
      if(newQty > 0) return addToCart(variantId, newQty);
    });
  }
  function cartSetBusy(busy, note){
    cartBusy = busy;
    if(!cartLines) return;
    cartLines.querySelectorAll('button').forEach(function(b){ b.disabled = busy; });
    if(checkoutBtn) checkoutBtn.disabled = busy;
    if(cartStatus) cartStatus.textContent = note || '';
  }
  function renderCart(){
    if(!cartCard || !cartLines) return;
    var items = (cart && cart.items) || [];
    if(!items.length){
      cartCard.hidden = true;
      cartLines.innerHTML = '';
      if(cartTotal) cartTotal.textContent = '';
      return;
    }
    cartCard.hidden = false;
    cartLines.innerHTML = '';
    var total = 0, currency = 'USD';
    items.forEach(function(line){
      var v = line.variant;
      currency = v.unitPrice.currency || currency;
      var lineTotal = Number(v.unitPrice.value) * line.quantity;
      total += lineTotal;

      var row = document.createElement('div');
      row.className = 'shop-line';

      var name = document.createElement('div');
      name.className = 'shop-line-name';
      name.textContent = v.name;
      var unit = document.createElement('div');
      unit.className = 'small';
      unit.textContent = money(v.unitPrice.value, v.unitPrice.currency) + ' each';
      name.appendChild(unit);
      row.appendChild(name);

      var controls = document.createElement('div');
      controls.className = 'shop-line-controls';
      var minus = document.createElement('button');
      minus.type = 'button'; minus.className = 'btn outline-dark shop-qty-btn';
      minus.textContent = '−';
      minus.setAttribute('aria-label', 'One fewer — ' + v.name);
      var count = document.createElement('span');
      count.className = 'shop-line-qty';
      count.textContent = String(line.quantity);
      var plus = document.createElement('button');
      plus.type = 'button'; plus.className = 'btn outline-dark shop-qty-btn';
      plus.textContent = '+';
      plus.setAttribute('aria-label', 'One more — ' + v.name);
      var remove = document.createElement('button');
      remove.type = 'button'; remove.className = 'btn outline-dark shop-remove';
      remove.textContent = 'Remove';
      controls.appendChild(minus);
      controls.appendChild(count);
      controls.appendChild(plus);
      controls.appendChild(remove);
      row.appendChild(controls);

      var lt = document.createElement('div');
      lt.className = 'shop-line-total';
      lt.textContent = money(lineTotal, v.unitPrice.currency);
      row.appendChild(lt);

      function guard(fn){
        return function(){
          if(cartBusy) return;
          cartSetBusy(true, 'Updating your cart…');
          fn().then(function(){ cartSetBusy(false, ''); })
               .catch(function(){ cartSetBusy(false, 'That update did not go through — please try again.'); });
        };
      }
      minus.addEventListener('click', guard(function(){
        return setLineQty(v.id, line.quantity, line.quantity - 1);
      }));
      plus.addEventListener('click', guard(function(){
        return setLineQty(v.id, line.quantity, Math.min(99, line.quantity + 1));
      }));
      remove.addEventListener('click', guard(function(){
        return removeLine(v.id, line.quantity);
      }));

      cartLines.appendChild(row);
    });
    if(cartTotal) cartTotal.textContent = 'Subtotal: ' + money(total, currency) +
      ' — shipping and tax are figured at checkout.';
  }
  if(checkoutBtn){
    checkoutBtn.addEventListener('click', function(){
      if(!cart || !cart.id) return;
      window.location.href = 'https://' + cfg.domain + '/cart/checkout?cartId=' +
        encodeURIComponent(cart.id) + '&currency=' + encodeURIComponent(cfg.currency);
    });
  }

  // ---------------- init ----------------

  fetch(new URL('site.config.json', rootUrl))
    .then(function(r){ if(!r.ok) throw new Error('config ' + r.status); return r.json(); })
    .then(function(c){
      var s = (c && c.shop) || {};
      cfg = {
        apiBase: s.apiBase || 'https://storefront-api.fourthwall.com/v1',
        storefrontToken: s.storefrontToken || '',
        domain: s.domain || 'your-lodge-shop.fourthwall.com',
        currency: s.currency || 'USD',
        collection: s.collection || 'all',
        // Fourthwall product names carry the lodge name with no
        // punctuation ("Your Lodge No 000 Polo"); strip that prefix
        // for display, derived from the config lodgeName.
        namePrefix: new RegExp('^' + String(c.lodgeName || '').replace(/\./g, '') + '\\s+'),
        shopUrl: c.shopUrl || ''
      };
      if(!cfg.storefrontToken) throw new Error('no storefront token in config');
      return fetchAllProducts();
    })
    .then(function(list){
      products = list.filter(function(p){
        return p && p.state && p.state.type === 'AVAILABLE' &&
          (!p.access || p.access.type === 'PUBLIC') &&
          Array.isArray(p.variants) && p.variants.length;
      });
      if(!products.length) throw new Error('no products returned');
      renderProducts();
      return loadCart();
    })
    .catch(function(){
      // Graceful failure: the static fallback inside #shop-products
      // (a plain link to the Fourthwall store) remains visible, and
      // the cart panel stays hidden. Nothing else to do.
      if(cartCard) cartCard.hidden = true;
    });
})();
