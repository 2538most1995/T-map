/* ═══════════════════════════════════════
   T-Map Admin — Application Logic
   ═══════════════════════════════════════ */

const $ = (s) => document.querySelector(s);
const $$ = (s) => document.querySelectorAll(s);

let places = [];
let editingId = null;
let formImages = [];

// ─── API ───
async function api(method, body) {
  const opts = { method, cache: 'no-store' };
  if (body && method === 'POST') {
    if (body instanceof FormData) {
      opts.body = body;
    } else {
      opts.headers = { 'Content-Type': 'application/json' };
      opts.body = JSON.stringify(body);
    }
  }
  const res = await fetch('api/places.php', opts);
  const json = await res.json();
  if (res.status === 401 && json.login) window.location.href = json.login;
  return json;
}

async function uploadApi(body) {
  const opts = { method: 'POST' };
  if (body instanceof FormData) {
    opts.body = body;
  } else {
    opts.headers = { 'Content-Type': 'application/json' };
    opts.body = JSON.stringify(body);
  }
  const res = await fetch('api/upload.php', opts);
  const json = await res.json();
  if (res.status === 401 && json.login) window.location.href = json.login;
  return json;
}

async function loadData() {
  const r = await api('GET');
  if (r.ok) places = r.data.places || [];
  return places;
}

// ─── Helpers ───
function imageFor(p) {
  const raw = (p?.images || [])[0] || '';
  return displayImageUrl(raw);
}

function displayImageUrl(raw) {
  if (!raw) return '';
  if (raw.startsWith('uploads/') || raw.startsWith('data:') || raw.startsWith('api/image_proxy.php')) return raw;
  return `api/image_proxy.php?url=${encodeURIComponent(raw)}`;
}

function truncate(s, n = 60) {
  s = String(s || '').replace(/\s+/g, ' ').trim();
  return s.length > n ? s.slice(0, n) + '...' : s;
}

function catCounts() {
  const m = {};
  places.forEach((p) => { m[p.category] = (m[p.category] || 0) + 1; });
  return m;
}

// ─── View Switching ───
const views = { dashboard: 'แดชบอร์ด', places: 'แหล่งเรียนรู้', form: '', import: 'นำเข้า KML' };

function switchView(name) {
  $$('.view').forEach((v) => v.hidden = true);
  const el = $(`#view${name.charAt(0).toUpperCase() + name.slice(1)}`);
  if (el) el.hidden = false;

  $$('.nav-item[data-view]').forEach((b) => b.classList.toggle('is-active', b.dataset.view === name));
  $('#pageTitle').textContent = views[name] || 'T-Map Admin';

  const actions = $('#headerActions');
  actions.innerHTML = '';
  if (name === 'places') {
    const btn = document.createElement('button');
    btn.className = 'btn btn-primary';
    btn.textContent = '+ เพิ่มแหล่งเรียนรู้';
    btn.addEventListener('click', () => openForm());
    actions.append(btn);
  }
}

// ─── Dashboard ───
function renderDashboard() {
  const published = places.filter((p) => p.status === 'published').length;
  const draft = places.length - published;
  const cats = Object.keys(catCounts()).length;

  $('#statGrid').innerHTML = `
    <div class="stat-card"><small>แหล่งเรียนรู้ทั้งหมด</small><strong>${places.length}</strong></div>
    <div class="stat-card"><small>เผยแพร่แล้ว</small><strong>${published}</strong></div>
    <div class="stat-card"><small>ร่าง</small><strong>${draft}</strong></div>
    <div class="stat-card"><small>หมวดหมู่</small><strong>${cats}</strong></div>
  `;

  const recent = [...places].sort((a, b) => (b.updated_at || '').localeCompare(a.updated_at || '')).slice(0, 8);
  renderPlaceCards($('#recentGrid'), recent);
}

// ─── Place Cards ───
function renderPlaceCards(container, list) {
  container.innerHTML = '';
  if (!list.length) {
    container.innerHTML = '<p style="color:var(--text-4);font-size:13px;grid-column:1/-1">ยังไม่มีข้อมูล</p>';
    return;
  }
  list.forEach((p) => {
    const card = document.createElement('div');
    card.className = 'pcard';
    const img = imageFor(p);
    const bgStyle = img ? `background-image:url('${img}')` : `background:linear-gradient(135deg,#5c6d3f,#b8860b)`;
    card.innerHTML = `
      <div class="pcard-img" style="${bgStyle}"></div>
      <div class="pcard-body">
        <h3>${p.title}</h3>
        <span class="badge">${p.category}</span>
        <p>${truncate(p.summary || p.content, 80)}</p>
      </div>
      <div class="pcard-actions">
        <button class="btn btn-sm btn-outline edit-btn" data-id="${p.id}">แก้ไข</button>
        <button class="btn btn-sm btn-ghost delete-btn" data-id="${p.id}" style="color:var(--error)">ลบ</button>
      </div>
    `;
    container.append(card);
  });

  container.querySelectorAll('.edit-btn').forEach((b) =>
    b.addEventListener('click', () => openForm(b.dataset.id))
  );
  container.querySelectorAll('.delete-btn').forEach((b) =>
    b.addEventListener('click', () => deletePlace(b.dataset.id))
  );
}

function renderPlaces() {
  renderPlaceCards($('#placeGrid'), places);
}

// ─── Form ───
function openForm(id) {
  editingId = id || null;
  const p = id ? places.find((x) => x.id === id) : null;

  $('#pageTitle').textContent = p ? `แก้ไข: ${p.title}` : 'เพิ่มแหล่งเรียนรู้ใหม่';
  $('#headerActions').innerHTML = '';

  $('#placeId').value = p?.id || '';
  $('#f_title').value = p?.title || '';
  $('#f_category').value = p?.category || 'ประวัติศาสตร์ท้องถิ่น';
  $('#f_lat').value = p?.lat || '';
  $('#f_lng').value = p?.lng || '';
  $('#f_area').value = p?.area || '';
  $('#f_era').value = p?.era || '';
  $('#f_keywords').value = p?.keywords || '';
  $('#f_summary').value = p?.summary || '';
  $('#f_content').value = p?.content || '';
  $('#f_status').value = p?.status || 'published';

  formImages = Array.isArray(p?.images) ? [...p.images].filter(Boolean) : [];
  syncImageFields();

  if (p?.title) $('#coverSearchQ').value = p.title;

  $$('.view').forEach((v) => v.hidden = true);
  $('#viewForm').hidden = false;
  $$('.nav-item[data-view]').forEach((b) => b.classList.remove('is-active'));
}

$('#cancelForm').addEventListener('click', () => {
  switchView('places');
  renderPlaces();
});

$('#placeForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const place = {
    id: $('#placeId').value,
    title: $('#f_title').value.trim(),
    category: $('#f_category').value,
    lat: +$('#f_lat').value,
    lng: +$('#f_lng').value,
    area: $('#f_area').value.trim(),
    era: $('#f_era').value.trim(),
    keywords: $('#f_keywords').value.trim(),
    image: formImages[0] || '',
    images: formImages,
    summary: $('#f_summary').value.trim(),
    content: $('#f_content').value.trim(),
    status: $('#f_status').value,
    source: 'T-Map Admin',
  };
  try {
    const r = await api('POST', { action: 'save', place });
    if (!r.ok) throw new Error(r.message);
    places = r.data.places || [];
    alert(r.message || 'บันทึกสำเร็จ');
    switchView('places');
    renderPlaces();
    renderDashboard();
  } catch (err) {
    alert('ข้อผิดพลาด: ' + err.message);
  }
});

// ─── Delete ───
async function deletePlace(id) {
  const p = places.find((x) => x.id === id);
  if (!confirm(`ลบ "${p?.title}" หรือไม่?`)) return;
  try {
    const r = await api('POST', { action: 'delete', id });
    if (!r.ok) throw new Error(r.message);
    places = r.data.places || [];
    renderPlaces();
    renderDashboard();
  } catch (err) {
    alert('ลบไม่สำเร็จ: ' + err.message);
  }
}

// ─── Cover Image Manager ───
function setCoverPreview(url) {
  const img = $('#coverImg');
  const empty = $('#coverEmpty');
  if (url) {
    img.src = displayImageUrl(url);
    img.classList.add('show');
    empty.style.display = 'none';
  } else {
    img.src = '';
    img.classList.remove('show');
    empty.style.display = '';
  }
}

function showCoverStatus(msg) {
  const el = $('#coverStatus');
  el.textContent = msg;
  el.hidden = false;
}
function hideCoverStatus() { $('#coverStatus').hidden = true; }

function syncImageFields() {
  $('#f_image').value = formImages[0] || '';
  $('#f_images').value = JSON.stringify(formImages);
  setCoverPreview(formImages[0] || '');
  renderImageList();
}

function addImageUrl(url) {
  const clean = String(url || '').trim();
  if (!clean || formImages.includes(clean)) return;
  formImages.push(clean);
  syncImageFields();
}

function removeImageAt(index) {
  formImages.splice(index, 1);
  syncImageFields();
}

function setCoverAt(index) {
  if (index <= 0 || !formImages[index]) return;
  const [selected] = formImages.splice(index, 1);
  formImages.unshift(selected);
  syncImageFields();
}

function renderImageList() {
  const list = $('#imageList');
  list.innerHTML = '';
  formImages.forEach((url, index) => {
    const item = document.createElement('div');
    item.className = `gallery-item${index === 0 ? ' is-cover' : ''}`;

    const thumb = document.createElement('button');
    thumb.type = 'button';
    thumb.className = 'gallery-thumb-btn';
    thumb.title = index === 0 ? 'รูปปก' : 'ตั้งเป็นรูปปก';
    thumb.addEventListener('click', () => setCoverAt(index));

    const img = document.createElement('img');
    img.src = displayImageUrl(url);
    img.alt = '';
    thumb.append(img);

    const label = document.createElement('span');
    label.className = 'gallery-badge';
    label.textContent = index === 0 ? 'ปก' : String(index + 1);

    const del = document.createElement('button');
    del.type = 'button';
    del.className = 'gallery-remove';
    del.title = 'ลบรูปนี้';
    del.textContent = '×';
    del.addEventListener('click', () => removeImageAt(index));

    item.append(thumb, label, del);
    list.append(item);
  });
}

// Cover tabs
$('#coverTabs').addEventListener('click', (e) => {
  const btn = e.target.closest('button[data-ctab]');
  if (!btn) return;
  $$('#coverTabs button').forEach((b) => b.classList.remove('is-active'));
  btn.classList.add('is-active');
  $$('.cover-panel').forEach((p) => p.hidden = p.dataset.cpanel !== btn.dataset.ctab);
});

// File upload
$('#coverFile').addEventListener('change', async function () {
  const files = Array.from(this.files || []);
  if (!files.length) return;
  const tooLarge = files.find((file) => file.size > 5 * 1024 * 1024);
  if (tooLarge) { alert(`ไฟล์ "${tooLarge.name}" ต้องไม่เกิน 5MB`); return; }
  showCoverStatus(`กำลังอัปโหลด ${files.length} รูป...`);
  try {
    for (const file of files) {
      const fd = new FormData();
      fd.append('action', 'upload');
      fd.append('image', file);
      const r = await uploadApi(fd);
      if (!r.ok) throw new Error(r.message);
      addImageUrl(r.url);
    }
    showCoverStatus('อัปโหลดรูปสำเร็จ ✓');
  } catch (err) {
    showCoverStatus('ผิดพลาด: ' + err.message);
  }
  this.value = '';
  setTimeout(hideCoverStatus, 3000);
});

// Drag and drop
const drop = $('#coverDrop');
drop.addEventListener('dragover', (e) => { e.preventDefault(); drop.classList.add('drag-over'); });
drop.addEventListener('dragleave', () => drop.classList.remove('drag-over'));
drop.addEventListener('drop', (e) => {
  e.preventDefault();
  drop.classList.remove('drag-over');
  const files = Array.from(e.dataTransfer?.files || []);
  if (files.length) {
    const dt = new DataTransfer();
    files.forEach((file) => dt.items.add(file));
    $('#coverFile').files = dt.files;
    $('#coverFile').dispatchEvent(new Event('change'));
  }
});

// URL fetch
$('#fetchUrlBtn').addEventListener('click', async () => {
  const url = $('#coverUrlInput').value.trim();
  if (!url) return;
  showCoverStatus('กำลังดาวน์โหลด...');
  try {
    const r = await uploadApi({ action: 'fetch_url', url });
    if (!r.ok) throw new Error(r.message);
    addImageUrl(r.url);
    showCoverStatus('เพิ่มรูปสำเร็จ ✓');
  } catch (err) {
    showCoverStatus('ผิดพลาด: ' + err.message);
  }
  setTimeout(hideCoverStatus, 3000);
});

// Image search
$('#searchImgBtn').addEventListener('click', async () => {
  const q = $('#coverSearchQ').value.trim();
  if (!q) return;
  const grid = $('#coverResults');
  grid.innerHTML = '<small style="grid-column:1/-1;text-align:center;padding:12px;color:var(--text-4)">กำลังค้นหา...</small>';
  try {
    const r = await uploadApi({ action: 'search', query: q });
    if (!r.ok) throw new Error(r.message);
    grid.innerHTML = '';
    if (!r.images?.length) {
      grid.innerHTML = '<small style="grid-column:1/-1;text-align:center;padding:12px;color:var(--text-4)">ไม่พบรูปภาพ</small>';
      return;
    }
    r.images.forEach((img) => {
      const item = document.createElement('button');
      item.type = 'button';
      item.className = 'cres-item';
      item.title = img.title;
      item.innerHTML = `<img src="${img.thumb}" alt="${img.title}" loading="lazy">`;
      item.addEventListener('click', async () => {
        showCoverStatus('กำลังดาวน์โหลด...');
        try {
          const r2 = await uploadApi({ action: 'fetch_url', url: img.url });
          if (!r2.ok) throw new Error(r2.message);
          addImageUrl(r2.url);
          showCoverStatus('เพิ่มรูปสำเร็จ ✓');
        } catch (err) {
          showCoverStatus('ผิดพลาด: ' + err.message);
        }
        setTimeout(hideCoverStatus, 3000);
      });
      grid.append(item);
    });
  } catch (err) {
    grid.innerHTML = '';
    showCoverStatus('ค้นหาไม่สำเร็จ: ' + err.message);
    setTimeout(hideCoverStatus, 3000);
  }
});

// Delete cover
$('#coverDel').addEventListener('click', () => {
  removeImageAt(0);
});

// ─── KML Import ───
$('#importForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const log = $('#importLog');
  log.textContent = 'กำลังนำเข้า KML...';
  try {
    const r = await api('POST', { action: 'import_kml_url', url: $('#kmlUrl').value });
    if (!r.ok) throw new Error(r.message);
    places = r.data.places || [];
    log.textContent = `นำเข้าสำเร็จ: ${places.length} แหล่งเรียนรู้`;
    renderDashboard();
    renderPlaces();
  } catch (err) {
    log.textContent = 'ผิดพลาด: ' + err.message;
  }
});

// ─── Nav ───
$$('.nav-item[data-view]').forEach((btn) =>
  btn.addEventListener('click', () => {
    switchView(btn.dataset.view);
    if (btn.dataset.view === 'dashboard') renderDashboard();
    if (btn.dataset.view === 'places') renderPlaces();
  })
);

// ─── Init ───
loadData().then(() => {
  renderDashboard();
  renderPlaces();
  switchView('dashboard');
}).catch((err) => console.error('Admin init error:', err));
