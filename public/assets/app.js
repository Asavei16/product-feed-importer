(() => {
  'use strict';

  const state = {
    csrf: '',
    uploadedFilename: '',
    page: 1,
    limit: 10,
    search: '',
    searchTimer: null,
  };

  const $ = (selector) => document.querySelector(selector);
  const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;',
  })[char]);

  async function request(url, options = {}) {
    const headers = new Headers(options.headers || {});
    headers.set('Accept', 'application/json');
    if (state.csrf && options.method && options.method !== 'GET') {
      headers.set('X-CSRF-Token', state.csrf);
    }
    const response = await fetch(url, {
      credentials: 'same-origin',
      ...options,
      headers,
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
      const error = new Error(data.message || `Request failed (${response.status})`);
      error.status = response.status;
      throw error;
    }
    return data;
  }

  function toast(message) {
    const element = $('#toast');
    element.textContent = message;
    element.classList.add('show');
    window.setTimeout(() => element.classList.remove('show'), 3200);
  }

  function showLogin() {
    $('#app-shell').classList.add('hidden');
    $('#login-screen').classList.remove('hidden');
    $('#password').focus();
  }

  function showApp() {
    $('#login-screen').classList.add('hidden');
    $('#app-shell').classList.remove('hidden');
    loadOverview();
    loadProducts();
    loadHistory();
    navigate();
  }

  async function checkSession() {
    try {
      const result = await request('/api/auth/status');
      if (result.authenticated) {
        state.csrf = result.csrf_token;
        showApp();
      } else {
        showLogin();
      }
    } catch (error) {
      showLogin();
      toast(error.message);
    }
  }

  $('#login-form').addEventListener('submit', async (event) => {
    event.preventDefault();
    const button = event.currentTarget.querySelector('button');
    const errorElement = $('#login-error');
    button.disabled = true;
    button.textContent = 'Signing in…';
    errorElement.textContent = '';
    try {
      const result = await request('/api/auth/login', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ password: $('#password').value }),
      });
      state.csrf = result.csrf_token;
      $('#password').value = '';
      showApp();
    } catch (error) {
      errorElement.textContent = error.message;
    } finally {
      button.disabled = false;
      button.textContent = 'Sign in';
    }
  });

  $('#logout-button').addEventListener('click', async () => {
    try {
      await request('/api/auth/logout', { method: 'POST' });
    } catch (error) {
      toast(error.message);
    }
    state.csrf = '';
    showLogin();
  });

  function navigate() {
    const page = (window.location.hash || '#overview').slice(1);
    const valid = ['overview', 'import', 'products', 'history'];
    const current = valid.includes(page) ? page : 'overview';
    document.querySelectorAll('.page').forEach((element) => element.classList.add('hidden'));
    $(`#page-${current}`).classList.remove('hidden');
    document.querySelectorAll('.nav-link[data-page]').forEach((link) => {
      link.classList.toggle('active', link.dataset.page === current);
    });
    $('#page-title').textContent = ({
      overview: 'Overview', import: 'Import feeds',
      products: 'Products', history: 'Import history',
    })[current];
    if (current === 'history') loadHistory();
    if (current === 'products') loadProducts();
  }
  window.addEventListener('hashchange', navigate);

  function statusPill(status) {
    const value = String(status || '').toLowerCase();
    const kind = value === 'completed' ? 'success'
      : value === 'failed' ? 'danger'
      : value === 'completed_with_errors' || value === 'dry_run' ? 'warning' : '';
    return `<span class="pill ${kind}">${escapeHtml(value.replaceAll('_', ' '))}</span>`;
  }

  function renderImportTable(items) {
    if (!items.length) return '<div class="empty-state">No imports yet. Upload your first supplier feed.</div>';
    return `<table><thead><tr><th>FILE</th><th>ROWS</th><th>IMPORTED</th><th>FAILED</th><th>STATUS</th><th>DATE</th></tr></thead><tbody>${
      items.map((item) => `<tr>
        <td class="product-name">${escapeHtml(item.filename)}</td>
        <td>${Number(item.total_rows)}</td><td>${Number(item.imported_rows)}</td>
        <td>${Number(item.failed_rows)}</td><td>${statusPill(item.status)}</td>
        <td>${escapeHtml(item.created_at)}</td></tr>`).join('')
    }</tbody></table>`;
  }

  async function loadOverview() {
    try {
      const [statsResponse, historyResponse] = await Promise.all([
        request('/api/dashboard/stats'),
        request('/api/imports?limit=5'),
      ]);
      const stats = statsResponse.data;
      $('#stat-products').textContent = stats.products;
      $('#stat-imports').textContent = stats.imports;
      $('#stat-success').textContent = stats.successful_imports;
      $('#stat-failed').textContent = stats.failed_imports;
      $('#overview-imports').innerHTML = renderImportTable(historyResponse.data);
      const latest = stats.latest_import;
      $('#latest-import').innerHTML = latest ? `
        <div class="latest-file">${escapeHtml(latest.filename)}</div>
        ${statusPill(latest.status)}
        <div class="latest-details">
          <div><span>Processed rows</span><strong>${Number(latest.total_rows)}</strong></div>
          <div><span>Imported rows</span><strong>${Number(latest.imported_rows)}</strong></div>
          <div><span>Failed rows</span><strong>${Number(latest.failed_rows)}</strong></div>
          <div><span>Executed at</span><strong>${escapeHtml(latest.created_at)}</strong></div>
        </div>` : '<p class="muted">No import has been executed yet.</p>';
    } catch (error) {
      toast(error.message);
    }
  }

  async function loadHistory() {
    try {
      const response = await request('/api/imports?limit=100');
      $('#history-table').innerHTML = renderImportTable(response.data);
    } catch (error) {
      $('#history-table').innerHTML = `<div class="empty-state">${escapeHtml(error.message)}</div>`;
    }
  }

  async function loadProducts() {
    try {
      const params = new URLSearchParams({
        page: String(state.page), limit: String(state.limit),
      });
      if (state.search) params.set('search', state.search);
      const response = await request(`/api/products?${params}`);
      const pagination = response.pagination;
      $('#product-count').textContent = `${pagination.total} products`;
      if (!response.data.length) {
        $('#products-table').innerHTML = '<div class="empty-state">No products match your search.</div>';
      } else {
        $('#products-table').innerHTML = `<table><thead><tr><th>SKU</th><th>PRODUCT NAME</th><th>PRICE</th><th>STOCK</th><th>LAST UPDATED</th></tr></thead><tbody>${
          response.data.map((product) => `<tr>
            <td class="sku">${escapeHtml(product.sku)}</td>
            <td class="product-name">${escapeHtml(product.name)}</td>
            <td>${Number(product.price).toFixed(2)}</td>
            <td>${Number(product.stock)}</td>
            <td>${escapeHtml(product.updated_at)}</td></tr>`).join('')
        }</tbody></table>`;
      }
      $('#products-pagination').innerHTML = `
        <span>Page ${pagination.current_page} of ${Math.max(1, pagination.total_pages)}</span>
        <div><button id="prev-page" ${pagination.current_page <= 1 ? 'disabled' : ''}>← Previous</button>
        <button id="next-page" ${pagination.current_page >= pagination.total_pages ? 'disabled' : ''}>Next →</button></div>`;
      $('#prev-page').addEventListener('click', () => { state.page--; loadProducts(); });
      $('#next-page').addEventListener('click', () => { state.page++; loadProducts(); });
    } catch (error) {
      $('#products-table').innerHTML = `<div class="empty-state">${escapeHtml(error.message)}</div>`;
    }
  }

  $('#product-search').addEventListener('input', (event) => {
    window.clearTimeout(state.searchTimer);
    state.searchTimer = window.setTimeout(() => {
      state.search = event.target.value.trim();
      state.page = 1;
      loadProducts();
    }, 250);
  });

  const fileInput = $('#feed-file');
  const dropZone = $('#drop-zone');
  fileInput.addEventListener('change', () => {
    const file = fileInput.files[0];
    if (!file) return;
    $('#selected-file').textContent = `${file.name} · ${(file.size / 1024).toFixed(1)} KB`;
    $('#selected-file').classList.remove('hidden');
  });
  ['dragenter', 'dragover'].forEach((eventName) => dropZone.addEventListener(eventName, (event) => {
    event.preventDefault(); dropZone.classList.add('dragover');
  }));
  ['dragleave', 'drop'].forEach((eventName) => dropZone.addEventListener(eventName, (event) => {
    event.preventDefault(); dropZone.classList.remove('dragover');
  }));
  dropZone.addEventListener('drop', (event) => {
    const file = event.dataTransfer.files[0];
    if (!file) return;
    const transfer = new DataTransfer(); transfer.items.add(file); fileInput.files = transfer.files;
    fileInput.dispatchEvent(new Event('change'));
  });

  $('#upload-form').addEventListener('submit', async (event) => {
    event.preventDefault();
    const file = fileInput.files[0];
    if (!file) return toast('Choose a CSV or XML file first.');
    if (!/\.(csv|xml)$/i.test(file.name)) return toast('Only CSV and XML files are supported.');
    if (file.size > 10 * 1024 * 1024) return toast('Maximum file size is 10 MB.');
    const button = event.currentTarget.querySelector('button[type="submit"]');
    button.disabled = true; button.textContent = 'Uploading…';
    $('#upload-status').textContent = '';
    $('#feed-ready').classList.add('hidden');
    $('#import-result').classList.add('hidden');
    try {
      const formData = new FormData();
      formData.append('feed', file);
      const response = await request('/api/upload', { method: 'POST', body: formData });
      state.uploadedFilename = response.data.filename;
      $('#feed-meta').textContent = `${response.data.original_filename} · ${response.data.rows} records detected · ${(response.data.size_bytes / 1024).toFixed(1)} KB`;
      $('#feed-ready').classList.remove('hidden');
      $('#upload-status').textContent = 'Upload complete';
      toast('Feed uploaded and parsed successfully.');
    } catch (error) {
      $('#upload-status').textContent = error.message;
      toast(error.message);
    } finally {
      button.disabled = false; button.textContent = 'Upload feed';
    }
  });

  async function runImport(dryRun) {
    if (!state.uploadedFilename) return;
    const button = dryRun ? $('#dry-run-button') : $('#import-button');
    button.disabled = true; button.textContent = dryRun ? 'Validating…' : 'Importing…';
    try {
      const response = await request('/api/import', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ filename: state.uploadedFilename, dry_run: dryRun }),
      });
      const result = response.data;
      $('#result-summary').textContent = dryRun
        ? 'Validation completed. No product records were changed.'
        : 'Feed processing has finished.';
      $('#result-status').outerHTML = `<span id="result-status" class="pill ${result.status === 'completed' ? 'success' : 'warning'}">${escapeHtml(result.status.replaceAll('_', ' '))}</span>`;
      const metrics = dryRun ? [
        ['Total rows', result.total], ['Would insert', result.would_insert],
        ['Would update', result.would_update], ['Invalid rows', result.failed],
      ] : [
        ['Total rows', result.total], ['Inserted', result.inserted],
        ['Updated', result.updated], ['Invalid rows', result.failed],
      ];
      $('#result-metrics').innerHTML = metrics.map(([label, value]) =>
        `<div class="result-metric"><span>${label}</span><strong>${Number(value)}</strong></div>`).join('');
      const invalid = result.invalid_products || [];
      $('#invalid-products').innerHTML = invalid.length ? `
        <h3>Rows requiring attention</h3><div class="table-wrap"><table><thead><tr><th>ROW</th><th>SKU</th><th>ERRORS</th></tr></thead><tbody>
        ${invalid.map((item) => `<tr><td>${Number(item.line)}</td><td>${escapeHtml(item.product?.sku || '')}</td><td>${escapeHtml(item.errors.join(' '))}</td></tr>`).join('')}
        </tbody></table></div>` : '';
      $('#import-result').classList.remove('hidden');
      toast(dryRun ? 'Dry-run completed.' : 'Products imported successfully.');
      await Promise.all([loadOverview(), loadProducts(), loadHistory()]);
    } catch (error) {
      toast(error.message);
    } finally {
      button.disabled = false;
      button.textContent = dryRun ? 'Run validation (dry-run)' : 'Import products';
    }
  }

  $('#dry-run-button').addEventListener('click', () => runImport(true));
  $('#import-button').addEventListener('click', () => runImport(false));

  checkSession();
})();