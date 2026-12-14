#!/usr/bin/env node
/*
 * Xuất bộ hình tĩnh của Toshi từ bộ khung chuyển động (mascot_rig.js + assets/mascot/layers.js):
 *   ../png/toshi*.png            – sáu biểu cảm, nền trong suốt, khổ 1400 px (nhân vật giữ đúng độ phân giải ảnh gốc)
 *   ../png/toshi-avatar-*.png    – ảnh đại diện vuông 1024 px (nền tím nhạt / nền tím có vầng sáng)
 * Dáng gốc lấy thẳng từ ảnh thương hiệu cung cấp; các biểu cảm khác do bộ khung nắn lại từ chính ảnh đó.
 * Dùng: node export_static.js [--out thư_mục] [--only toshi-nhay-mat,toshi-avatar-tim]      (cần Playwright/Chromium)
 */
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

const arg = (k, d) => { const i = process.argv.indexOf('--' + k); return i > 0 ? process.argv[i + 1] : d; };
const OUT = path.resolve(arg('out', path.join(__dirname, '..', 'png')));
const ONLY = (arg('only', '') || '').split(',').filter(Boolean);

const SIZE = 1400;                               // khổ ảnh biểu cảm
const VIEW = { scale: 1, x: 73, y: 112 };        // chừa lề quanh nhân vật để đầu nghiêng / tay giơ không bị cắt
const NO_SPARK = [0, 0, 0];
// tên file -> tư thế (các thông số xem MascotRig.REST trong mascot_rig.js)
const POSES = {
  'toshi':              {},                                                                                   // dáng gốc: vẫy chào
  'toshi-cuoi-tit-mat': { eyeL: 1, eyeR: 1, eyeLStyle: 'happy', eyeRStyle: 'happy', mouth: 1.12, brow: 5 },
  'toshi-nhay-mat':     { eyeR: 1, eyeRStyle: 'happy', mouth: 0.9, brow: 3, thumb: 9, headTilt: 3 },
  'toshi-mim-cuoi':     { mouth: 0.1, headTilt: -2, spark: NO_SPARK },
  'toshi-thu-gian':     { eyeL: 1, eyeR: 1, mouth: 0.22, headTilt: -3.5, arm: 7, hand: 8, spark: NO_SPARK },
  'toshi-hao-hung':     { mouth: 1.3, brow: 7, arm: -9, hand: -8, headTilt: 2, sy: 1.015, sx: 0.99 },
};

const C = { purple: '#5B2982', deep: '#3E1A5C', gold: '#FBB61B' };
const LIGHT = 'radial-gradient(circle at 50% 46%, #FFFFFF 0%, #F9F5FC 38%, #F1EAF7 70%, #E5D9EE 100%)';
const r1 = (v) => Math.round(v * 10) / 10;
const star4 = (cx, cy, R, k = 0.2) => { const q = R * k; return `M${r1(cx)} ${r1(cy - R)}Q${r1(cx + q)} ${r1(cy - q)} ${r1(cx + R)} ${r1(cy)}Q${r1(cx + q)} ${r1(cy + q)} ${r1(cx)} ${r1(cy + R)}Q${r1(cx - q)} ${r1(cy + q)} ${r1(cx - R)} ${r1(cy)}Q${r1(cx - q)} ${r1(cy - q)} ${r1(cx)} ${r1(cy - R)}Z`; };
// bóng đổ dưới chân (toạ độ ảnh gốc: giữa hai bàn chân là 585, 1228)
const shadow = (v) => `<svg style="position:absolute;left:0;top:0" width="1024" height="1024"><defs><radialGradient id="sh"><stop offset="0" stop-color="${C.deep}" stop-opacity="0.34"/><stop offset="0.6" stop-color="${C.deep}" stop-opacity="0.16"/><stop offset="1" stop-color="${C.deep}" stop-opacity="0"/></radialGradient></defs>`
  + `<ellipse cx="${r1(v.x + 591 * v.scale)}" cy="${r1(v.y + 1220 * v.scale)}" rx="${r1(390 * v.scale)}" ry="${r1(44 * v.scale)}" fill="url(#sh)"/></svg>`;
// Nhân vật nằm gọn trong hình tròn tâm (584, 642), bán kính 651 px của ảnh gốc -> đặt vào hình tròn tâm (cx, cy), bán kính r
const fit = (cx, cy, r) => { const s = r / 651; return { scale: s, x: cx - 584 * s, y: cy - 642 * s }; };

// Ảnh đại diện. Theo Toshiko Brand Kit: vàng chỉ là màu nhấn (không làm nền lớn); nhân vật có nhiều mảng tím nên
// không đặt thẳng lên nền tím mà đứng trong một vầng sáng.
const AVATARS = {
  'toshi-avatar-tim-nhat': () => {
    const view = fit(512, 516, 488);
    return { view, bg: `<div style="position:absolute;inset:0;background:${LIGHT}"></div>${shadow(view)}` };
  },
  'toshi-avatar-tim': () => {
    const view = fit(512, 512, 418);
    const stars = [[92, 170, 15], [178, 78, 9], [922, 150, 13], [952, 262, 8], [70, 842, 10], [150, 934, 14], [884, 912, 15], [958, 800, 9]]
      .map(([x, y, r]) => `<path d="${star4(x, y, r)}" fill="${C.gold}"/>`).join('');
    return { view, bg: `<div style="position:absolute;inset:0;background:${C.purple}"></div>`
      + `<div style="position:absolute;left:72px;top:72px;width:880px;height:880px;border-radius:50%;background:${LIGHT}"></div>`
      + `<svg style="position:absolute;left:0;top:0" width="1024" height="1024">${stars}</svg>${shadow(view)}` };
  },
};

(async () => {
  fs.mkdirSync(OUT, { recursive: true });
  const browser = await chromium.launch();
  const page = await browser.newPage({ viewport: { width: SIZE, height: SIZE }, deviceScaleFactor: 1 });
  const problems = [];
  page.on('pageerror', (e) => problems.push('pageerror: ' + e.message));
  page.on('console', (m) => { if (m.type() === 'error') problems.push('console: ' + m.text()); });
  await page.goto('file://' + path.resolve(__dirname, 'static.html'));
  await page.evaluate(() => window.READY);
  const want = (name) => !ONLY.length || ONLY.includes(name);
  const shot = async (name, o, transparent) => {
    await page.evaluate((opt) => window.drawStatic(opt), o);
    await page.screenshot({ path: path.join(OUT, name + '.png'), clip: { x: 0, y: 0, width: o.size[0], height: o.size[1] }, omitBackground: transparent });
    console.log('  ' + name + '.png');
  };
  for (const [name, pose] of Object.entries(POSES)) if (want(name)) await shot(name, { size: [SIZE, SIZE], pose, view: VIEW }, true);
  for (const [name, make] of Object.entries(AVATARS)) if (want(name)) await shot(name, Object.assign({ size: [1024, 1024], pose: {} }, make()), false);
  await browser.close();
  if (problems.length) { console.error('Có lỗi trong trang:\n' + problems.join('\n')); process.exit(1); }
  console.log('đã ghi ảnh PNG vào ' + OUT);
})().catch((e) => { console.error(e); process.exit(1); });
