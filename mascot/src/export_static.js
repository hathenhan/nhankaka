#!/usr/bin/env node
/*
 * Xuất bộ ảnh tĩnh của Toshi từ toshi.js:
 *   ../svg/*.svg      – vector từng tư thế / biểu cảm (dùng cho in ấn, thiết kế)
 *   ../png/*.png      – ảnh nền trong suốt 2000 px + ảnh đại diện vuông 1024 px
 * Dùng: node export_static.js        (cần Playwright/Chromium để xuất PNG; thêm --svg-only nếu chỉ cần SVG)
 */
const fs = require('fs');
const path = require('path');
const Toshi = require('./toshi.js');

const OUT_SVG = path.resolve(__dirname, '..', 'svg');
const OUT_PNG = path.resolve(__dirname, '..', 'png');
const P = Toshi.POSES;
const HEAD = '120 14 800 800';          // khung cận mặt (đầu + ngôi sao + tay vẫy)

// tên file -> { pose, viewBox?, label }
const ITEMS = {
  'toshi':            { pose: { mouth: 0.5 }, label: 'Toshi vẫy chào' },                                  // hình chính
  'toshi-tren-dem':   { pose: { mouth: 0.5, cushion: true }, label: 'Toshi vẫy chào trên đệm' },
  'toshi-chao':       { pose: P.chao, label: 'Toshi vẫy chào (miệng khép)' },
  'toshi-cuoi':       { pose: P.cuoi, label: 'Toshi cười tít mắt' },
  'toshi-nhay-mat':   { pose: P.nhay, label: 'Toshi nháy mắt' },
  'toshi-thu-gian':   { pose: Object.assign({ cushion: true }, P.thuGian), label: 'Toshi thư giãn' },
  'toshi-mat-xa':     { pose: Object.assign({}, P.matXa, { happyL: true, happyR: true, mouth: 0.45 }), label: 'Toshi mát-xa “nhào bột”' },
  'toshi-an-mung':    { pose: P.haiTay, label: 'Toshi giơ hai tay ăn mừng' },
  'toshi-mat':        { pose: { mouth: 0.5, shadow: false, showTail: false }, viewBox: HEAD, label: 'Toshi – cận mặt' },
  'toshi-mat-nhay':   { pose: Object.assign({ shadow: false, showTail: false }, P.nhay), viewBox: HEAD, label: 'Toshi – cận mặt nháy mắt' },
};

fs.mkdirSync(OUT_SVG, { recursive: true });
const svgs = {};
for (const [name, it] of Object.entries(ITEMS)) {
  // uid riêng cho từng file để khi nhúng nhiều SVG vào cùng một trang, id gradient không đụng nhau
  const uid = (name.replace(/[^a-z]/g, '').slice(5, 11) || 'toshi') + '_';
  svgs[name] = Toshi.svg(it.pose, { uid, viewBox: it.viewBox, label: it.label });
  fs.writeFileSync(path.join(OUT_SVG, name + '.svg'), svgs[name] + '\n');
}
console.log(`đã ghi ${Object.keys(svgs).length} file SVG vào ${OUT_SVG}`);
if (process.argv.includes('--svg-only')) process.exit(0);

(async () => {
  const { chromium } = require('playwright');
  fs.mkdirSync(OUT_PNG, { recursive: true });
  const browser = await chromium.launch();
  const shot = async (file, html, w, h, transparent) => {
    const page = await browser.newPage({ viewport: { width: w, height: h }, deviceScaleFactor: 1 });
    await page.setContent(`<html><body style="margin:0;background:${transparent ? 'transparent' : '#fff'}">${html}</body></html>`);
    await page.screenshot({ path: path.join(OUT_PNG, file), omitBackground: !!transparent });
    await page.close();
  };
  const sized = (svg, w) => svg.replace('<svg ', `<svg width="${w}" style="display:block" `);
  // ảnh nền trong suốt, rộng 2000 px
  for (const name of ['toshi', 'toshi-tren-dem', 'toshi-cuoi', 'toshi-nhay-mat', 'toshi-thu-gian', 'toshi-mat-xa', 'toshi-an-mung']) {
    await shot(name + '.png', sized(svgs[name], 2000), 2000, 2200, true);
  }
  // ảnh đại diện vuông 1024 px. Theo Toshiko Brand Kit: vàng chỉ là màu nhấn (không làm nền lớn) và thân tím của
  // Toshi không đặt thẳng lên nền tím, nên có hai bản: nền tím nhạt (purple-tint) và nền tím có vầng sáng phía sau.
  const light = `radial-gradient(circle at 50% 45%, #FFFFFF 0%, ${Toshi.C.lav} 55%, ${Toshi.C.lavShade} 100%)`;
  const avatar = `<div style="width:1024px;height:1024px;background:${light};display:flex;align-items:center;justify-content:center;overflow:hidden">${sized(svgs['toshi-mat'], 940)}</div>`;
  await shot('toshi-avatar-tim-nhat.png', avatar, 1024, 1024, false);
  // vầng sáng tròn 900 px cắt gọn phần thân dưới; nền tím còn lại thành viền khi nền tảng bo tròn ảnh đại diện
  const avatarMoon = `<div style="width:1024px;height:1024px;background:${Toshi.C.purple};display:flex;align-items:center;justify-content:center">`
    + `<div style="position:relative;width:900px;height:900px;border-radius:50%;overflow:hidden;background:${light}">`
    + `<div style="position:absolute;left:40px;top:84px">${sized(svgs['toshi-mat'], 820)}</div></div></div>`;
  await shot('toshi-avatar-tim.png', avatarMoon, 1024, 1024, false);
  await browser.close();
  console.log(`đã ghi ảnh PNG vào ${OUT_PNG}`);
})().catch((e) => { console.error(e); process.exit(1); });
