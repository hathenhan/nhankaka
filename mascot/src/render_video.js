#!/usr/bin/env node
/*
 * Xuất video "Toshi xin chào" từ scene.html.
 * Mỗi khung hình: gọi window.renderAt(t) trong Chromium (Playwright), chụp PNG, đẩy thẳng sang ffmpeg.
 * Kết quả giống hệt nhau ở mọi lần chạy (không phụ thuộc tốc độ máy).
 *
 * Dùng:
 *   node render_video.js --out ../toshi-xin-chao.mp4 --audio build/audio.wav            (dọc 1080x1920)
 *   node render_video.js --layout wide --out ../toshi-xin-chao-16x9.mp4 --audio build/audio.wav
 *   node render_video.js --still 2.6 --out khung.png                                     (chụp một khung hình)
 * Cần: Node, Playwright (Chromium), ffmpeg (libx264 + aac).
 */
const { chromium } = require('playwright');
const { spawn } = require('child_process');
const path = require('path');
const fs = require('fs');

function args() {
  const a = { layout: 'tall', out: 'toshi-xin-chao.mp4', crf: '15', audio: null, still: null, from: null, to: null };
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
  const wide = a.layout === 'wide';
  const W = wide ? 1920 : 1080, H = wide ? 1080 : 1920;
  const url = 'file://' + path.resolve(__dirname, 'scene.html') + '?render=1' + (wide ? '&layout=wide' : '');
  const browser = await chromium.launch();
  const page = await browser.newPage({ viewport: { width: W, height: H }, deviceScaleFactor: 1 });
  const problems = [];
  page.on('pageerror', (e) => problems.push('pageerror: ' + e.message));
  page.on('console', (m) => { if (m.type() === 'error') problems.push('console: ' + m.text()); });
  page.on('requestfailed', (r) => problems.push('requestfailed: ' + r.url()));
  await page.goto(url);
  await page.evaluate(() => window.READY);
  const scene = await page.evaluate(() => window.SCENE);
  if (scene.width !== W || scene.height !== H) throw new Error('Kích thước cảnh không khớp');

  if (a.still != null) {
    await page.evaluate((t) => window.renderAt(t), Number(a.still));
    await page.screenshot({ path: a.out });
    await browser.close();
    console.log('đã chụp', a.out, `(t = ${a.still}s)`);
    return;
  }

  const fps = scene.fps;
  const f0 = a.from != null ? Math.round(Number(a.from) * fps) : 0;
  const f1 = a.to != null ? Math.round(Number(a.to) * fps) : Math.round(scene.duration * fps);
  const ff = ['-y', '-loglevel', 'error', '-f', 'image2pipe', '-framerate', String(fps), '-c:v', 'png', '-i', '-'];
  if (a.audio) ff.push('-ss', String(f0 / fps), '-i', a.audio);
  ff.push(
    // RGB -> YUV theo chuẩn BT.709 (gắn nhãn đầy đủ) để màu tím / vàng thương hiệu không bị lệch khi phát
    '-vf', 'scale=out_color_matrix=bt709:out_range=tv,format=yuv420p',
    '-c:v', 'libx264', '-preset', 'slow', '-crf', String(a.crf), '-profile:v', 'high', '-pix_fmt', 'yuv420p',
    '-color_primaries', 'bt709', '-color_trc', 'bt709', '-colorspace', 'bt709', '-color_range', 'tv',
    '-g', String(fps * 2), '-movflags', '+faststart', '-metadata', 'title=Toshi xin chào');
  if (a.audio) ff.push('-c:a', 'aac', '-b:a', '192k', '-ar', '48000', '-shortest');
  ff.push(a.out);
  const enc = spawn('ffmpeg', ff, { stdio: ['pipe', 'inherit', 'inherit'] });
  const done = new Promise((res, rej) => { enc.on('close', (c) => (c === 0 ? res() : rej(new Error('ffmpeg thoát với mã ' + c)))); enc.on('error', rej); });
  const t0 = Date.now();
  for (let f = f0; f < f1; f++) {
    await page.evaluate((t) => window.renderAt(t), f / fps);
    const png = await page.screenshot({ type: 'png' });
    if (!enc.stdin.write(png)) await new Promise((r) => enc.stdin.once('drain', r));
    if ((f - f0) % 60 === 59) process.stdout.write(`  ${f - f0 + 1}/${f1 - f0} khung hình (${((Date.now() - t0) / 1000).toFixed(0)}s)\n`);
  }
  enc.stdin.end();
  await done;
  await browser.close();
  if (problems.length) { console.error('Có lỗi trong trang:\n' + problems.join('\n')); process.exit(1); }
  console.log(`xong: ${a.out}  ${W}x${H}  ${f1 - f0} khung hình @ ${fps} fps  (${(fs.statSync(a.out).size / 1e6).toFixed(2)} MB)`);
})().catch((e) => { console.error(e); process.exit(1); });
