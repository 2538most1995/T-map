<?php
declare(strict_types=1);

require __DIR__ . '/api/auth.php';
requireAdminPage();
?>
<!doctype html>
<html lang="th">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>T-Map Admin — จัดการระบบ</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Thai:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="assets/admin.css" />
</head>
<body>
  <div class="admin-shell">
    <!-- Sidebar Nav -->
    <aside class="admin-side">
      <a class="admin-brand" href="admin.php">
        <svg viewBox="0 0 64 64" width="28" height="36"><path d="M31.5 3 38 20h-5l9 17h-6l12 23H16l12-23h-6l9-17h-5L31.5 3Z" fill="#d7a328" stroke="#d7a328" stroke-width="2"/><path d="M11 60h42M24 60V43h15v17" fill="none" stroke="#d7a328" stroke-width="2"/></svg>
        <span><strong>T-Map</strong><small>Admin Panel</small></span>
      </a>
      <nav class="admin-nav" id="adminNav">
        <button class="nav-item is-active" data-view="dashboard" type="button">
          <svg viewBox="0 0 20 20" width="18" height="18"><rect x="2" y="2" width="7" height="7" rx="1.5" fill="none" stroke="currentColor" stroke-width="1.5"/><rect x="11" y="2" width="7" height="4" rx="1.5" fill="none" stroke="currentColor" stroke-width="1.5"/><rect x="2" y="11" width="7" height="4" rx="1.5" fill="none" stroke="currentColor" stroke-width="1.5"/><rect x="11" y="8" width="7" height="7" rx="1.5" fill="none" stroke="currentColor" stroke-width="1.5"/></svg>
          แดชบอร์ด
        </button>
        <button class="nav-item" data-view="places" type="button">
          <svg viewBox="0 0 20 20" width="18" height="18"><path d="M10 2C6.5 2 4 5 4 8c0 4 6 10 6 10s6-6 6-10c0-3-2.5-6-6-6z" fill="none" stroke="currentColor" stroke-width="1.5"/><circle cx="10" cy="8" r="2" fill="none" stroke="currentColor" stroke-width="1.5"/></svg>
          แหล่งเรียนรู้
        </button>
        <button class="nav-item" data-view="import" type="button">
          <svg viewBox="0 0 20 20" width="18" height="18"><path d="M10 3v10M6 9l4 4 4-4M3 15v2h14v-2" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
          นำเข้า KML
        </button>
      </nav>
      <div class="admin-side-foot">
        <span class="admin-user">เข้าสู่ระบบ: <?= htmlspecialchars((string) ($_SESSION['admin_username'] ?? 'admin'), ENT_QUOTES, 'UTF-8') ?></span>
        <a href="logout.php" class="nav-item nav-back">
          <svg viewBox="0 0 20 20" width="18" height="18"><path d="M13 5l4 5-4 5M17 10H7M7 4H4v12h3" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
          ออกจากระบบ
        </a>
        <a href="index.php" class="nav-item nav-back">
          <svg viewBox="0 0 20 20" width="18" height="18"><path d="M12 4l-6 6 6 6" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
          กลับเว็บไซต์
        </a>
      </div>
    </aside>

    <!-- Main Content -->
    <main class="admin-main">
      <header class="admin-header" id="adminHeader">
        <h1 id="pageTitle">แดชบอร์ด</h1>
        <div class="admin-header-actions" id="headerActions"></div>
      </header>

      <div class="admin-content" id="adminContent">
        <!-- Dashboard View (default) -->
        <section class="view" id="viewDashboard">
          <div class="stat-grid" id="statGrid"></div>
          <div class="section-card">
            <h2>แหล่งเรียนรู้ล่าสุด</h2>
            <div class="place-grid" id="recentGrid"></div>
          </div>
        </section>

        <!-- Places View -->
        <section class="view" id="viewPlaces" hidden>
          <div class="place-grid" id="placeGrid"></div>
        </section>

        <!-- Add/Edit Form View -->
        <section class="view" id="viewForm" hidden>
          <form class="form-card" id="placeForm">
            <input id="placeId" type="hidden" />
            <div class="form-row">
              <label class="form-field">
                <span>ชื่อแหล่งเรียนรู้ <b>*</b></span>
                <input id="f_title" required type="text" placeholder="เช่น วัดเสนาสนาราม" />
              </label>
              <label class="form-field">
                <span>หมวดหมู่ <b>*</b></span>
                <select id="f_category">
                  <option>ประวัติศาสตร์ท้องถิ่น</option>
                  <option>สายน้ำและวิถีชีวิต</option>
                  <option>วัดและศรัทธา</option>
                  <option>ภูมิปัญญา</option>
                  <option>ประเพณี</option>
                  <option>ธรรมชาติ</option>
                </select>
              </label>
            </div>
            <div class="form-row">
              <label class="form-field">
                <span>ละติจูด <b>*</b></span>
                <input id="f_lat" required step="any" type="number" />
              </label>
              <label class="form-field">
                <span>ลองจิจูด <b>*</b></span>
                <input id="f_lng" required step="any" type="number" />
              </label>
            </div>
            <div class="form-row">
              <label class="form-field">
                <span>พื้นที่/ตำบล</span>
                <input id="f_area" type="text" placeholder="เลือกพื้นที่" />
              </label>
              <label class="form-field">
                <span>ช่วงเวลา/สมัย</span>
                <input id="f_era" type="text" placeholder="เช่น สมัยอยุธยา" />
              </label>
            </div>
            <label class="form-field">
              <span>คำสำคัญ</span>
              <input id="f_keywords" type="text" placeholder="เช่น วัด, อยุธยา" />
            </label>
            <label class="form-field">
              <span>คำอธิบายสั้น</span>
              <textarea id="f_summary" rows="3" maxlength="400" placeholder="สรุปเนื้อหาโดยย่อ..."></textarea>
            </label>
            <label class="form-field">
              <span>เนื้อหาเต็ม</span>
              <textarea id="f_content" rows="6" placeholder="รายละเอียดสำหรับคลังความรู้"></textarea>
            </label>

            <!-- Image Gallery Manager -->
            <div class="cover-mgr">
              <span class="cover-mgr-label">รูปภาพแหล่งเรียนรู้</span>
              <input id="f_image" type="hidden" />
              <input id="f_images" type="hidden" />
              <div class="cover-preview" id="coverPreview">
                <img id="coverImg" src="" alt="" />
                <div class="cover-empty" id="coverEmpty">
                  <svg viewBox="0 0 48 48" width="36" height="36"><rect x="6" y="10" width="36" height="28" rx="4" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="17" cy="22" r="4" fill="none" stroke="currentColor" stroke-width="1.5"/><path d="M6 34l10-10 8 8 6-6 12 12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                  <small>ยังไม่มีรูปปก</small>
                </div>
                <button class="cover-del" id="coverDel" type="button" title="ลบรูปปก">✕</button>
              </div>
              <div class="gallery-hint">รูปแรกจะใช้เป็นรูปปก คลิกรูปอื่นเพื่อตั้งเป็นรูปปกได้</div>
              <div class="gallery-list" id="imageList"></div>
              <div class="cover-tabs" id="coverTabs">
                <button type="button" class="is-active" data-ctab="upload">📁 อัปโหลด</button>
                <button type="button" data-ctab="url">🔗 ลิงก์</button>
                <button type="button" data-ctab="search">🌐 ค้นจากเน็ต</button>
              </div>
              <div class="cover-panel" data-cpanel="upload" id="panelUpload">
                <label class="cover-drop" id="coverDrop" for="coverFile">
                  <input type="file" id="coverFile" accept="image/*" multiple />
                  <strong>คลิกหรือลากไฟล์มาวาง</strong>
                  <small>เลือกได้หลายรูป · JPG, PNG, WebP ≤ 5MB ต่อรูป</small>
                </label>
              </div>
              <div class="cover-panel" data-cpanel="url" id="panelUrl" hidden>
                <div class="cover-input-row">
                  <input type="url" id="coverUrlInput" placeholder="วาง URL รูปภาพ..." />
                  <button class="btn btn-primary btn-sm" type="button" id="fetchUrlBtn">ดึงรูป</button>
                </div>
              </div>
              <div class="cover-panel" data-cpanel="search" id="panelSearch" hidden>
                <div class="cover-input-row">
                  <input type="text" id="coverSearchQ" placeholder="ค้นหารูปภาพ..." />
                  <button class="btn btn-primary btn-sm" type="button" id="searchImgBtn">ค้นหา</button>
                </div>
                <div class="cover-results" id="coverResults"></div>
              </div>
              <div class="cover-status" id="coverStatus" hidden></div>
            </div>

            <label class="form-field">
              <span>สถานะ</span>
              <select id="f_status">
                <option value="draft">ร่าง (ยังไม่เผยแพร่)</option>
                <option value="published" selected>เผยแพร่</option>
              </select>
            </label>
            <div class="form-actions">
              <button class="btn btn-outline" type="button" id="cancelForm">ยกเลิก</button>
              <button class="btn btn-primary" type="submit">บันทึก</button>
            </div>
          </form>
        </section>

        <!-- Import View -->
        <section class="view" id="viewImport" hidden>
          <div class="section-card" style="max-width:600px">
            <h2>นำเข้าจาก Google My Maps (KML)</h2>
            <p style="color:var(--text-3);font-size:13px;margin:0 0 16px">วาง URL ของ KML จาก Google My Maps เพื่อนำเข้าข้อมูลแหล่งเรียนรู้ทั้งหมด</p>
            <form id="importForm">
              <label class="form-field">
                <span>KML URL</span>
                <input id="kmlUrl" type="url" value="https://www.google.com/maps/d/u/0/kml?mid=1kDnykKJtseKQxSLY22rUvxHDFO77uwBW&forcekml=1" />
              </label>
              <button class="btn btn-primary" type="submit" style="margin-top:12px">นำเข้าข้อมูล</button>
            </form>
            <div class="import-log" id="importLog"></div>
          </div>
        </section>
      </div>
    </main>
  </div>

  <div class="modal-backdrop" id="modalBackdrop"></div>
  <script src="assets/admin.js"></script>
</body>
</html>
