#!/usr/bin/env node
// Xuất các bảng giới thiệu mascot (mascot/sheets/*.html, khổ 1440×810) ra PNG 2880×1620.
//   node render_sheets.js            → xuất tất cả
//   node render_sheets.js <tên-tệp>  → chỉ xuất một bảng (vd. toshi-01-gioi-thieu)
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright');

const DIR = path.join(__dirname, '..', 'sheets');
const W = 1440, H = 810, SCALE = 2;

(async () => {
  const only = process.argv[2];
  const files = fs.readdirSync(DIR).filter(f => f.endsWith('.html') && (!only || f === only + '.html')).sort();
  if (!files.length) { console.error('Không tìm thấy bảng nào trong', DIR); process.exit(1); }
  const browser = await chromium.launch();
  const page = await browser.newPage({ viewport: { width: W, height: H }, deviceScaleFactor: SCALE });
  const problems = [];
  page.on('console', m => { if (m.type() === 'error') problems.push(m.text()); });
  page.on('requestfailed', r => problems.push('không tải được: ' + r.url()));
  for (const f of files) {
    await page.goto('file://' + path.join(DIR, f));
    await page.evaluate(async () => {
      await document.fonts.ready;
      await Promise.all([...document.images].map(i => i.decode().catch(() => {})));
    });
    // Báo lỗi nếu nội dung tràn khỏi khung hoặc ảnh/phông không tải được.
    const info = await page.evaluate(() => {
      const root = document.body.firstElementChild;
      const r = root.getBoundingClientRect();
      const over = [];
      for (const el of root.querySelectorAll('*')) {
        const b = el.getBoundingClientRect();
        if (b.width && b.height && (b.bottom > r.bottom + 0.5 || b.right > r.right + 0.5)) over.push(el.tagName + ' ' + (el.textContent || '').trim().slice(0, 30));
      }
      const broken = [...document.images].filter(i => !i.naturalWidth).map(i => i.getAttribute('src'));
      return { w: r.width, h: r.height, scrollH: root.scrollHeight, over, broken };
    });
    // Mỗi kiểu chữ phải nạp được từ thư mục fonts/ (không rơi về phông hệ thống).
    info.fonts = await page.evaluate(async () => {
      const specs = ['800 36px Montserrat', '700 20px Montserrat', '400 16px "Be Vietnam Pro"', '500 13px "Be Vietnam Pro"', '600 16px "Be Vietnam Pro"'];
      const missing = [];
      for (const s of specs) { const faces = await document.fonts.load(s, 'Tận tâm'); if (!faces.length) missing.push(s); }
      return missing;
    });
    if (info.w !== W || info.h !== H) problems.push(`${f}: khung ${info.w}×${info.h}`);
    if (info.scrollH > H) problems.push(`${f}: nội dung cao ${info.scrollH}px, tràn khung`);
    if (info.over.length) problems.push(`${f}: phần tử tràn khung: ${info.over.slice(0, 5).join(' | ')}`);
    if (info.broken.length) problems.push(`${f}: ảnh lỗi: ${info.broken.join(', ')}`);
    if (info.fonts.length) problems.push(`${f}: thiếu phông: ${info.fonts.join(', ')}`);
    const out = path.join(DIR, f.replace(/\.html$/, '.png'));
    await page.screenshot({ path: out, clip: { x: 0, y: 0, width: W, height: H } });
    console.log('đã xuất', path.relative(process.cwd(), out));
  }
  await browser.close();
  if (problems.length) { console.error('CÓ VẤN ĐỀ:\n- ' + problems.join('\n- ')); process.exit(1); }
})();
