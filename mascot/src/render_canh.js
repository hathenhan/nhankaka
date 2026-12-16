#!/usr/bin/env node
/*
 * Xuất ảnh tĩnh, video và ảnh động của cảnh "Toshi đồng hành" (scene_thuyen.html).
 * Mỗi khung hình: gọi window.renderAt(t) trong Chromium (Playwright), chụp PNG, đẩy thẳng sang ffmpeg,
 * nên kết quả giống hệt nhau ở mọi lần chạy.
 *
 * Dùng (đứng trong mascot/src):
 *   node render_canh.js --still auto --out ../dong-hanh/toshi-dong-hanh.png      ảnh tĩnh (khung SCENE.still của cảnh; hoặc ghi số giây)
 *   node render_canh.js --out ../dong-hanh/toshi-dong-hanh.mp4 --loops 2         video H.264, lặp vòng 6 giây hai lần
 *   node render_canh.js --frames build/khung --fps 15                            dãy PNG của một vòng lặp (để dựng GIF)
 *   thêm --tat nang,hoa  để tắt bớt lớp (xem danh sách trong scene_thuyen.html)
 * Cần: Node, Playwright (Chromium), ffmpeg (libx264).
 */
const { chromium } = require('playwright');
const { spawn } = require('child_process');
const path = require('path');
const fs = require('fs');

function args() {
  const a = { out: null, still: null, frames: null, loops: '1', fps: null, crf: '16', tat: '' };
  const v = process.argv.slice(2);
  for (let i = 0; i < v.length; i++) {
    const k = v[i].replace(/^--/, '');
    if (!(k in a)) throw new Error('Tham số lạ: ' + v[i]);
    a[k] = v[++i];
  }
  return a;
}

(async () => {
  const a = args();
  const url = 'file://' + path.resolve(__dirname, 'scene_thuyen.html') + '?render=1' + (a.tat ? '&tat=' + encodeURIComponent(a.tat) : '');
  const browser = await chromium.launch();
  const probe = await browser.newPage();
  const problems = [];
  const watch = (page) => {
    page.on('pageerror', (e) => problems.push('pageerror: ' + e.message));
    page.on('console', (m) => { if (m.type() === 'error') problems.push('console: ' + m.text()); });
    page.on('requestfailed', (r) => problems.push('requestfailed: ' + r.url().slice(0, 120)));
  };
  watch(probe);
  await probe.goto(url);
  await probe.evaluate(() => window.READY);
  const scene = await probe.evaluate(() => window.SCENE);
  await probe.close();
  const page = await browser.newPage({ viewport: { width: scene.width, height: scene.height }, deviceScaleFactor: 1 });
  watch(page);
  await page.goto(url);
  await page.evaluate(() => window.READY);
  const fail = () => { if (problems.length) { console.error('Có lỗi trong trang:\n' + problems.join('\n')); process.exit(1); } };

  if (a.still != null) {
    const t = a.still === 'auto' ? scene.still : Number(a.still);
    await page.evaluate((x) => window.renderAt(x), t);
    await page.screenshot({ path: a.out });
    await browser.close(); fail();
    console.log(`đã chụp ${a.out}  ${scene.width}x${scene.height}  (t = ${t}s)`);
    return;
  }

  const fps = a.fps ? Number(a.fps) : scene.fps;
  const perLoop = Math.round(scene.duration * fps);
  if (Math.abs(perLoop - scene.duration * fps) > 1e-6) throw new Error('fps phải chia hết vòng lặp ' + scene.duration + ' giây');
  const total = perLoop * Number(a.loops);

  if (a.frames) {
    fs.mkdirSync(a.frames, { recursive: true });
    for (let f = 0; f < perLoop; f++) {
      await page.evaluate((t) => window.renderAt(t), f / fps);
      await page.screenshot({ path: path.join(a.frames, `k${String(f).padStart(4, '0')}.png`) });
    }
    await browser.close(); fail();
    console.log(`xong: ${perLoop} khung hình @ ${fps} fps trong ${a.frames}`);
    return;
  }

  const enc = spawn('ffmpeg', ['-y', '-loglevel', 'error', '-f', 'image2pipe', '-framerate', String(fps), '-c:v', 'png', '-i', '-',
    // RGB -> YUV theo chuẩn BT.709 (gắn nhãn đầy đủ) để màu không bị lệch khi phát
    '-vf', 'scale=out_color_matrix=bt709:out_range=tv,format=yuv420p',
    '-c:v', 'libx264', '-preset', 'slow', '-crf', String(a.crf), '-profile:v', 'high', '-pix_fmt', 'yuv420p',
    '-color_primaries', 'bt709', '-color_trc', 'bt709', '-colorspace', 'bt709', '-color_range', 'tv',
    '-g', String(fps * 2), '-movflags', '+faststart', '-metadata', 'title=Toshi đồng hành', a.out], { stdio: ['pipe', 'inherit', 'inherit'] });
  const done = new Promise((res, rej) => { enc.on('close', (c) => (c === 0 ? res() : rej(new Error('ffmpeg thoát với mã ' + c)))); enc.on('error', rej); });
  const t0 = Date.now();
  const cache = [];                                             // các vòng sau dùng lại đúng những khung hình của vòng đầu
  for (let f = 0; f < total; f++) {
    const i = f % perLoop;
    if (!cache[i]) {
      await page.evaluate((t) => window.renderAt(t), i / fps);
      cache[i] = await page.screenshot({ type: 'png' });
    }
    if (!enc.stdin.write(cache[i])) await new Promise((r) => enc.stdin.once('drain', r));
    if (f % 60 === 59) process.stdout.write(`  ${f + 1}/${total} khung hình (${((Date.now() - t0) / 1000).toFixed(0)}s)\n`);
  }
  enc.stdin.end();
  await done;
  await browser.close(); fail();
  console.log(`xong: ${a.out}  ${scene.width}x${scene.height}  ${total} khung hình @ ${fps} fps  (${(fs.statSync(a.out).size / 1e6).toFixed(2)} MB)`);
})().catch((e) => { console.error(e); process.exit(1); });
