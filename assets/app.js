/* ═══════════════════════════════════════
   T-Map Public — App Logic
   ═══════════════════════════════════════ */

const state = {
  places: [],
  filtered: [],
  activeCategory: 'ทั้งหมด',
  selected: null,
  zoom: 1,
};

const $ = (sel) => document.querySelector(sel);
const $$ = (sel) => document.querySelectorAll(sel);

const els = {
  sidebar: $('#sidebar'),
  sidebarBody: $('#sidebarBody'),
  hamburger: $('#hamburger'),
  overlay: $('#overlay'),
  searchInput: $('#searchInput'),
  globalSearch: $('#globalSearch'),
  filters: $('#filters'),
  placeList: $('#placeList'),
  footerCount: $('#footerCount'),
  // Detail strip
  detailStrip: $('#detailStrip'),
  detailNum: $('#detailNum'),
  detailTitle: $('#detailTitle'),
  detailThumb: $('#detailThumb'),
  detailSummary: $('#detailSummary'),
  detailMore: $('#detailMore'),
  detailNav: $('#detailNav'),
  closeDetail: $('#closeDetail'),
  // Map
  mapCanvas: $('#mapCanvas'),
  mapMarkers: $('#mapMarkers'),
  previewCard: $('#previewCard'),
  previewImg: $('#previewImg'),
  previewTitle: $('#previewTitle'),
  previewCat: $('#previewCat'),
  previewEra: $('#previewEra'),
  previewDesc: $('#previewDesc'),
  previewGo: $('#previewGo'),
  closePreview: $('#closePreview'),
  zoomIn: $('#zoomIn'),
  zoomOut: $('#zoomOut'),
  resetMap: $('#resetMap'),
  shareMap: $('#shareMap'),
  printMap: $('#printMap'),
  // Detail modal
  detailModal: $('#detailModal'),
  detailModalClose: $('#detailModalClose'),
  modalHero: $('#modalHero'),
  modalGallery: $('#modalGallery'),
  modalCategory: $('#modalCategory'),
  modalEra: $('#modalEra'),
  modalTitle: $('#modalTitle'),
  modalInfo: $('#modalInfo'),
  modalBody: $('#modalBody'),
  modalNavBtn: $('#modalNavBtn'),
  modalShareBtn: $('#modalShareBtn'),
};

// ─── Data ───
async function loadPlaces() {
  const res = await fetch('api/places.php', { cache: 'no-store' });
  const json = await res.json();
  if (!json.ok) throw new Error(json.message || 'โหลดข้อมูลไม่สำเร็จ');
  return json.data;
}

// ─── Helpers ───
function truncate(text, limit = 160) {
  const s = String(text || '').replace(/\s+/g, ' ').trim();
  return s.length > limit ? s.slice(0, limit) + '...' : s;
}

function imageFor(place) {
  const urls = place?.images || [];
  const raw = urls[0] || '';
  if (!raw) return '';
  // Local/relative URLs work directly
  if (raw.startsWith('uploads/') || raw.startsWith('data:')) return raw;
  // External URLs go through proxy to avoid CORS/blocked issues
  return `api/image_proxy.php?url=${encodeURIComponent(raw)}`;
}

function placeEra(place) {
  return place?.era || (place?.category === 'วัดและศรัทธา' ? 'สมัยอยุธยา' : '');
}

function categories() {
  return ['ทั้งหมด', ...new Set(state.places.map((p) => p.category).filter(Boolean))];
}

function fallbackGradient(place) {
  const tones = [
    ['#5c6d3f','#b8860b'], ['#3d6b5e','#c49321'], ['#6a4f26','#4a7856'],
    ['#4c6538','#d0a02a'], ['#2f5c4a','#a84f2a'], ['#3a5a40','#c9a227'],
  ];
  const hash = [...(place?.id || 'x')].reduce((s, c) => s + c.charCodeAt(0), 0);
  const [a, b] = tones[hash % tones.length];
  return `linear-gradient(135deg, ${a}, ${b})`;
}

function setThumbBg(el, place) {
  const img = imageFor(place);
  if (img) {
    el.style.backgroundImage = `url("${img}")`;
  } else {
    el.style.backgroundImage = fallbackGradient(place);
  }
}

// ─── Map layout & tambon anchors ───
const MAP_IMAGE = { width: 1302, height: 1208 };

// Hand-aligned to the pins printed on sena-district-map.png. Keeping these
// anchors independent of the database coordinates makes every clickable area
// land on the correct illustrated tambon.
const TAMBON_ANCHORS = {
  'sena-01': { x: 47.6, y: 13.0 }, // ลาดงา
  'sena-02': { x: 75.5, y: 26.5 }, // บ้านแพน
  'sena-03': { x: 67.3, y: 21.2 }, // บ้านโพธิ์
  'sena-04': { x: 48.9, y: 22.4 }, // รางจรเข้
  'sena-05': { x: 60.7, y: 13.5 }, // หัวเวียง
  'sena-06': { x: 62.8, y: 5.9 },  // บ้านกระทุ่ม
  'sena-07': { x: 47.0, y: 31.0 }, // เจ้าเสด็จ
  'sena-08': { x: 47.7, y: 44.0 }, // บ้านแถว
  'sena-09': { x: 61.1, y: 38.3 }, // เจ้าเจ็ด
  'sena-10': { x: 68.5, y: 36.8 }, // เสนา
  'sena-11': { x: 66.7, y: 44.7 }, // สามกอ
  'sena-12': { x: 77.1, y: 47.4 }, // บางนมโค
  'sena-13': { x: 45.3, y: 66.8 }, // ชายนา
  'sena-14': { x: 57.6, y: 65.9 }, // มารวิชัย
  'sena-15': { x: 70.0, y: 71.9 }, // สามตุ่ม
  'sena-16': { x: 66.8, y: 54.0 }, // บ้านหลวง
  'sena-17': { x: 30.8, y: 72.2 }, // ดอนทอง
};

function syncMapCanvas() {
  const mapArea = $('.map-area');
  if (!mapArea || !els.mapCanvas) return;

  const area = mapArea.getBoundingClientRect();
  const scale = Math.min(area.width / MAP_IMAGE.width, area.height / MAP_IMAGE.height);
  els.mapCanvas.style.width = `${MAP_IMAGE.width * scale}px`;
  els.mapCanvas.style.height = `${MAP_IMAGE.height * scale}px`;
}

// ─── Bounds & fallback projection ───
function getBounds() {
  const lats = state.places.map((p) => +p.lat);
  const lngs = state.places.map((p) => +p.lng);
  return {
    minLat: Math.min(...lats), maxLat: Math.max(...lats),
    minLng: Math.min(...lngs), maxLng: Math.max(...lngs),
  };
}

function project(place) {
  const anchor = TAMBON_ANCHORS[place.id];
  if (anchor) return anchor;

  const b = getBounds();
  const pad = 16;
  const x = pad + ((place.lng - b.minLng) / Math.max(b.maxLng - b.minLng, .001)) * (100 - pad * 2);
  const y = pad + (1 - (place.lat - b.minLat) / Math.max(b.maxLat - b.minLat, .001)) * (100 - pad * 2);
  return { x, y };
}

// ─── Filters ───
function applyFilters() {
  const q = `${els.searchInput.value} ${els.globalSearch.value}`.trim().toLowerCase();
  state.filtered = state.places.filter((p) => {
    const catOk = state.activeCategory === 'ทั้งหมด' || p.category === state.activeCategory;
    const hay = `${p.title} ${p.category} ${p.summary} ${p.content} ${p.keywords || ''}`.toLowerCase();
    return catOk && (!q || hay.includes(q));
  });
  renderList();
}

function renderFilters() {
  els.filters.innerHTML = '';
  categories().forEach((cat) => {
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = `chip${cat === state.activeCategory ? ' is-active' : ''}`;
    btn.textContent = cat;
    btn.addEventListener('click', () => {
      state.activeCategory = cat;
      renderFilters();
      applyFilters();
    });
    els.filters.append(btn);
  });
}

// ─── Place List ───
function renderList() {
  els.placeList.innerHTML = '';
  state.filtered.forEach((place) => {
    const idx = state.places.findIndex((p) => p.id === place.id);
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = `place-card${state.selected?.id === place.id ? ' is-active' : ''}`;

    const img = imageFor(place);
    const thumbStyle = img
      ? `background-image:url('${img.replace(/'/g, '%27')}')`
      : `background:${fallbackGradient(place)}`;

    btn.innerHTML = `
      <span class="num-badge">${idx + 1}</span>
      <span class="place-thumb" style="${thumbStyle}"></span>
      <span class="place-info">
        <strong>${place.title}</strong>
        <small>${truncate(place.summary || place.category, 40)}</small>
      </span>
      <span class="place-arrow">›</span>
    `;
    btn.addEventListener('mouseenter', () => showPreview(place, false));
    btn.addEventListener('mouseleave', () => hidePreview(false));
    btn.addEventListener('click', () => showPreview(place, true));
    els.placeList.append(btn);
  });
}

// ─── Markers ───
function renderMarkers() {
  els.mapMarkers.innerHTML = '';
  state.places.forEach((place, i) => {
    const pt = project(place);
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = `marker${state.selected?.id === place.id ? ' is-active' : ''}`;
    btn.style.left = `${pt.x}%`;
    btn.style.top = `${pt.y}%`;
    btn.dataset.id = place.id;
    btn.setAttribute('aria-label', place.title);
    btn.innerHTML = `<span>${i + 1}</span>`;
    btn.title = place.title.replace(/^ประวัติศาสตร์ต[ำํ]บล/u, 'ตำบล');
    btn.addEventListener('mouseenter', () => showPreview(place, false, btn));
    btn.addEventListener('mouseleave', () => hidePreview(false));
    btn.addEventListener('click', (e) => { e.stopPropagation(); showPreview(place, true, btn); });
    els.mapMarkers.append(btn);
  });
}

// ─── Select / Preview ───
function selectPlace(place) {
  state.selected = place;
  const idx = state.places.findIndex((p) => p.id === place.id) + 1;

  // Preview card
  els.previewTitle.textContent = place.title;
  els.previewCat.textContent = place.category;
  els.previewEra.textContent = placeEra(place);
  els.previewDesc.textContent = truncate(place.summary || place.content, 180);
  setThumbBg(els.previewImg, place);

  // Detail strip
  els.detailNum.textContent = idx;
  els.detailTitle.textContent = place.title;
  els.detailSummary.textContent = truncate(place.summary || place.content, 200);
  setThumbBg(els.detailThumb, place);

  // Active states
  $$('.marker').forEach((m) => m.classList.toggle('is-active', m.getAttribute('aria-label') === place.title));
  $$('.place-card').forEach((c) => {
    const t = c.querySelector('strong')?.textContent;
    c.classList.toggle('is-active', t === place.title);
  });
}

let previewTimer;
let previewLocked = false;
let previewAnchor = null;
let previewRaf = 0;

function positionPreview(anchor) {
  if (!anchor) return;

  const mapRect = $('.map-area').getBoundingClientRect();
  const anchorRect = anchor.getBoundingClientRect();
  const card = els.previewCard;
  const cardRect = card.getBoundingClientRect();
  const cardW = Math.min(cardRect.width || 300, mapRect.width - 24);
  const cardH = Math.min(cardRect.height || 320, mapRect.height - 24);
  const margin = 12;
  const gap = 16;

  const anchorX = anchorRect.left - mapRect.left + anchorRect.width / 2;
  const anchorY = anchorRect.top - mapRect.top + anchorRect.height / 2;
  const maxLeft = Math.max(margin, mapRect.width - cardW - margin);
  const maxTop = Math.max(margin, mapRect.height - cardH - margin);
  const clampLeft = (value) => Math.min(Math.max(value, margin), maxLeft);
  const clampTop = (value) => Math.min(Math.max(value, margin), maxTop);
  const rawCandidates = [
    { placement: 'right', left: anchorX + gap, top: anchorY - cardH / 2 },
    { placement: 'left', left: anchorX - cardW - gap, top: anchorY - cardH / 2 },
    { placement: 'bottom', left: anchorX - cardW / 2, top: anchorY + gap },
    { placement: 'top', left: anchorX - cardW / 2, top: anchorY - cardH - gap },
  ];
  const candidates = rawCandidates.map((candidate, index) => {
    const left = clampLeft(candidate.left);
    const top = clampTop(candidate.top);
    const overflow =
      Math.max(0, margin - candidate.left) +
      Math.max(0, candidate.left + cardW - (mapRect.width - margin)) +
      Math.max(0, margin - candidate.top) +
      Math.max(0, candidate.top + cardH - (mapRect.height - margin));
    return { ...candidate, left, top, score: overflow * 100 + index };
  });
  const best = candidates.sort((a, b) => a.score - b.score)[0];

  card.dataset.placement = best.placement;
  card.style.setProperty('--preview-left', `${Math.round(best.left)}px`);
  card.style.setProperty('--preview-top', `${Math.round(best.top)}px`);
}

function schedulePreviewPosition(anchor = previewAnchor) {
  previewAnchor = anchor;
  cancelAnimationFrame(previewRaf);
  previewRaf = requestAnimationFrame(() => positionPreview(previewAnchor));
}

function markerForPlace(place) {
  if (!place?.id) return null;
  return Array.from(els.mapMarkers.querySelectorAll('.marker')).find((marker) => marker.dataset.id === place.id) || null;
}

function showPreview(place, lock, anchor = null) {
  clearTimeout(previewTimer);
  selectPlace(place);
  previewAnchor = anchor || markerForPlace(place);
  positionPreview(previewAnchor);
  schedulePreviewPosition(previewAnchor);
  if (lock) previewLocked = true;
  els.previewCard.classList.add('is-visible');
}

function hidePreview(force = false) {
  if (previewLocked && !force) return;
  previewTimer = setTimeout(() => {
    els.previewCard.classList.remove('is-visible');
    if (force) previewLocked = false;
  }, 120);
}

// ─── Zoom ───
function setZoom(val) {
  state.zoom = Math.max(1, Math.min(1.3, val));
  document.documentElement.style.setProperty('--map-scale', state.zoom);
  if (els.previewCard.classList.contains('is-visible')) schedulePreviewPosition();
}

// ─── Init ───
function bootstrap(data) {
  state.places = data.places || [];
  state.filtered = state.places;
  syncMapCanvas();
  els.footerCount.textContent = `${state.places.length} แหล่งเรียนรู้`;
  renderFilters();
  renderList();
  renderMarkers();
  if (state.places.length) selectPlace(state.places[0]);
}

// ─── Events ───
els.searchInput.addEventListener('input', applyFilters);
els.globalSearch.addEventListener('input', () => {
  els.searchInput.value = els.globalSearch.value;
  applyFilters();
});

els.zoomIn.addEventListener('click', () => setZoom(state.zoom + .05));
els.zoomOut.addEventListener('click', () => setZoom(state.zoom - .05));
els.resetMap.addEventListener('click', () => setZoom(1));
els.printMap.addEventListener('click', () => window.print());
els.shareMap.addEventListener('click', async () => {
  await navigator.clipboard.writeText(location.href);
  alert('คัดลอกลิงก์แล้ว');
});

// Preview interactions
$('.map-area').addEventListener('click', (e) => {
  if (!e.target.closest('.marker') && !e.target.closest('.preview-card')) hidePreview(true);
});
els.previewCard.addEventListener('mouseenter', () => clearTimeout(previewTimer));
els.previewCard.addEventListener('mouseleave', () => hidePreview(false));
els.closePreview.addEventListener('click', () => hidePreview(true));
window.addEventListener('resize', () => {
  syncMapCanvas();
  if (els.previewCard.classList.contains('is-visible')) schedulePreviewPosition();
});

// ─── Detail Modal ───
function proxyUrl(raw) {
  if (!raw) return '';
  if (raw.startsWith('uploads/') || raw.startsWith('data:')) return raw;
  return `api/image_proxy.php?url=${encodeURIComponent(raw)}`;
}

function openDetail(place) {
  if (!place) return;

  // Hero image
  const imgs = place.images || [];
  const heroUrl = imgs[0] ? proxyUrl(imgs[0]) : '';
  els.modalHero.style.backgroundImage = heroUrl ? `url("${heroUrl}")` : fallbackGradient(place);

  // Gallery thumbnails (if more than 1 image)
  els.modalGallery.innerHTML = '';
  if (imgs.length > 1) {
    imgs.forEach((url, i) => {
      const thumb = document.createElement('button');
      thumb.type = 'button';
      thumb.className = `gallery-thumb${i === 0 ? ' is-active' : ''}`;
      thumb.style.backgroundImage = `url("${proxyUrl(url)}")`;
      thumb.addEventListener('click', () => {
        els.modalHero.style.backgroundImage = `url("${proxyUrl(url)}")`;
        els.modalGallery.querySelectorAll('.gallery-thumb').forEach((t) => t.classList.remove('is-active'));
        thumb.classList.add('is-active');
      });
      els.modalGallery.append(thumb);
    });
  }

  // Meta
  els.modalCategory.textContent = place.category || 'แหล่งเรียนรู้';
  els.modalEra.textContent = placeEra(place);
  els.modalTitle.textContent = place.title;

  // Info grid
  const infoParts = [];
  if (place.area) infoParts.push(['พื้นที่', place.area]);
  if (place.era) infoParts.push(['ช่วงเวลา', place.era]);
  if (place.lat && place.lng) infoParts.push(['พิกัด', `${(+place.lat).toFixed(4)}, ${(+place.lng).toFixed(4)}`]);
  if (place.keywords) infoParts.push(['คำสำคัญ', place.keywords]);
  if (place.source) infoParts.push(['แหล่งข้อมูล', place.source]);
  els.modalInfo.innerHTML = infoParts.map(([k, v]) => `<dl class="info-item"><dt>${k}</dt><dd>${v}</dd></dl>`).join('');
  els.modalInfo.style.display = infoParts.length ? '' : 'none';

  // Body text — show full content
  const fullText = place.content || place.summary || 'ไม่มีข้อมูลเพิ่มเติม';
  els.modalBody.textContent = fullText;

  // Nav button
  els.modalNavBtn.href = `https://www.google.com/maps/dir/?api=1&destination=${place.lat},${place.lng}`;

  // Open modal
  els.detailModal.classList.add('is-open');
  document.body.style.overflow = 'hidden';
}

function closeDetailModal() {
  els.detailModal.classList.remove('is-open');
  document.body.style.overflow = '';
}

els.detailModalClose.addEventListener('click', closeDetailModal);
els.detailModal.addEventListener('click', (e) => {
  if (e.target === els.detailModal) closeDetailModal();
});
els.modalShareBtn.addEventListener('click', async () => {
  const text = `${state.selected?.title} — T-Map แหล่งเรียนรู้ อ.เสนา`;
  if (navigator.share) {
    await navigator.share({ title: text, url: location.href });
  } else {
    await navigator.clipboard.writeText(location.href);
    alert('คัดลอกลิงก์แล้ว');
  }
});
document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape' && els.detailModal.classList.contains('is-open')) closeDetailModal();
});

// Detail strip buttons → open modal
els.detailMore.addEventListener('click', () => openDetail(state.selected));
els.detailNav.addEventListener('click', () => {
  if (!state.selected) return;
  window.open(`https://www.google.com/maps/dir/?api=1&destination=${state.selected.lat},${state.selected.lng}`, '_blank');
});
els.closeDetail.addEventListener('click', () => {
  els.detailStrip.style.display = 'none';
});

// Preview card → open modal
els.previewGo.addEventListener('click', () => openDetail(state.selected));

// Mobile menu
els.hamburger.addEventListener('click', () => {
  const open = els.sidebar.classList.toggle('is-open');
  els.hamburger.classList.toggle('is-open', open);
  els.overlay.classList.toggle('is-visible', open);
});
els.overlay.addEventListener('click', () => {
  els.sidebar.classList.remove('is-open');
  els.hamburger.classList.remove('is-open');
  els.overlay.classList.remove('is-visible');
});

// Boot
loadPlaces()
  .then(bootstrap)
  .catch((err) => console.error('T-Map:', err));
