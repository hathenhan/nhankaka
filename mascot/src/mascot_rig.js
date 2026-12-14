/*
 * Bộ khung chuyển động cho mascot Toshiko.
 *
 * Mascot là một ảnh 3D một dáng do thương hiệu cung cấp (goc/mascot-goc.png). Ảnh được tách nền và chia lớp
 * (tools/build_layers.py -> assets/mascot/layers.js), rồi vẽ bằng WebGL trên lưới tam giác để tạo chuyển động
 * mà không vẽ lại nhân vật:
 *   body  - thân + đầu: nghiêng đầu, nhún, khăn bay, tim đập, biểu tượng nảy; miệng khớp tiếng (tính trong shader)
 *   eyes  - miếng dán mắt nhắm ("closed") và mắt cười ("happy")
 *   arm   - cánh tay vẫy: xoay quanh vai, bàn tay gập thêm ở cổ tay; ở gốc tay có vẽ thêm phần ống tay vốn khuất dưới khăn
 *           (phần khuất này đứng yên với thân, phần nhìn thấy xoay theo tay, ở giữa uốn mềm: xem shoulderWeight)
 *   shade - bóng mà đuôi khăn + nẹp vai đổ lên ống tay (lớp nhân màu, dính với thân): tay xoay tới đâu bóng vẫn nằm đúng chỗ
 *   occ   - đuôi khăn + nẹp vai, vẽ đè lên tay (tay luồn ra từ phía sau)
 *   spark - ba nét lấp lánh cạnh bàn tay
 * Ở tư thế nghỉ (MascotRig.REST) hình vẽ ra trùng với ảnh gốc.
 *
 * Dùng:  const rig = await MascotRig.create(canvas);  rig.draw(pose, { scale, x, y });
 * Toạ độ: điểm ảnh của ảnh gốc 1254 x 1254 (x sang phải, y xuống dưới).
 */
(function (root) {
  'use strict';
  const RAD = Math.PI / 180;
  const clamp = (x, a = 0, b = 1) => Math.max(a, Math.min(b, x));
  const smooth = (a, b, x) => { const t = clamp((x - a) / (b - a)); return t * t * (3 - 2 * t); };

  // ---------------------------------------------------------------- các mốc đo trên ảnh gốc
  const FACE_ANG = -8 * RAD;                                   // mặt hơi nghiêng: bên phải cao hơn
  const FC = Math.cos(FACE_ANG), FS = Math.sin(FACE_ANG);
  const FEET = [585, 1228];                                    // điểm đứng (giữa hai bàn chân)
  const NECK = { pivot: [580, 606], x0: 300, y0: 612, slope: -0.098 };   // đường cổ: phía trên là đầu
  const MOUTH = { c: [656, 417], cos: Math.cos(-9 * RAD), sin: Math.sin(-9 * RAD), a: 60, top: 9, depth: 92, relax: 55, kMin: 0.16 };
  const BROWS = [{ c: [476, 280], ss: 50, st: 17 }, { c: [753, 241], ss: 44, st: 15 }];
  const HEART = { c: [690, 735], R: 128, amp: 0.17 };
  const ICONS = [{ c: [575, 912] }, { c: [692, 912] }, { c: [798, 908] }];
  const ICON_R = 64, ICON_AMP = 0.24, ICON_LIFT = 7;
  const THUMB = { c: [440, 735], rx: 135, ry: 175, flat: 0.62 };
  const SHOULDER = [829, 574.5];                               // tâm xoay tay vẫy: mút đuôi khăn, nơi viền trên của ống tay chui xuống dưới khăn
  const WRIST = [968, 568];
  const HAND_AX = (() => { const dx = 1050 - 968, dy = 500 - 568, l = Math.hypot(dx, dy); return [dx / l, dy / l]; })();
  const THUMB_TIP = [1005, 396];
  const HEART_POINT = [690, 735];

  const REST = {
    x: 0, y: 0,                 // dời cả người (y âm = lên)
    sx: 1, sy: 1,               // co giãn quanh điểm đứng
    lean: 0, rot: 0,            // ngả người / xoay cả người (độ; dương = sang phải)
    headTilt: 0, headDx: 0, headDy: 0,
    mouth: 1,                   // 0 = ngậm, 1 = mở như ảnh gốc (cho phép tới ~1.2)
    eyeL: 0, eyeR: 0,           // 0 = mở, 1 = nhắm (giá trị giữa = đang chớp)
    eyeLStyle: 'closed', eyeRStyle: 'closed',   // 'closed' (chớp) hoặc 'happy' (mắt cười)
    brow: 0,                    // nhướn mày (px)
    arm: 0, hand: 0,            // tay vẫy: xoay quanh vai / gập cổ tay (độ; dương = ra ngoài)
    thumb: 0,                   // nhấc bàn tay "thích" (px)
    cape: 0, capeAmp: 0,        // pha (rad) và biên độ khăn bay
    heart: 0,                   // tim đập 0..1
    icons: [0, 0, 0],           // ba biểu tượng sản phẩm nảy 0..1
    breath: 0,                  // nhịp thở -1..1
    spark: [1, 1, 1],           // ba nét lấp lánh 0..1
    alpha: 1,
  };

  // ---------------------------------------------------------------- biến dạng
  function globalXf(px, py, P, o) {
    let gx = (px - FEET[0]) * P.sx, gy = (py - FEET[1]) * P.sy;
    if (P.lean) gx += -gy * Math.tan(P.lean * RAD);
    if (P.rot) { const c = Math.cos(P.rot * RAD), s = Math.sin(P.rot * RAD); const rx = gx * c - gy * s; gy = gx * s + gy * c; gx = rx; }
    o[0] = FEET[0] + gx + P.x; o[1] = FEET[1] + gy + P.y;
    return o;
  }

  function bulge(px, py, c, R, amp, lift, o) {                 // phồng tròn quanh c (như nút bấm nảy lên)
    const dx = px - c[0], dy = py - c[1];
    const r2 = (dx * dx + dy * dy) / (R * R);
    if (r2 >= 1) { o[0] = px; o[1] = py; return; }
    const f = (1 - r2) * (1 - r2);
    o[0] = px + dx * f * amp; o[1] = py + dy * f * amp - lift * f;
  }

  const tmp = [0, 0];
  function deformBody(x, y, P, o) {
    let px = x, py = y;
    // (miệng không biến dạng trên lưới: mép môi là đường nét sắc, lưới tam giác sẽ làm răng cưa — xem FS_SRC)
    if (P.brow) {
      for (const b of BROWS) {
        const dx = x - b.c[0], dy = y - b.c[1];
        const s = dx * FC + dy * FS, t = -dx * FS + dy * FC;
        const w = Math.exp(-(s * s) / (2 * b.ss * b.ss) - (t * t) / (2 * b.st * b.st));
        px += w * P.brow * FS; py -= w * P.brow * FC;
      }
    }
    if (P.heart) { bulge(px, py, HEART.c, HEART.R, HEART.amp * P.heart, 0, tmp); px = tmp[0]; py = tmp[1]; }
    for (let i = 0; i < 3; i++) {
      if (P.icons[i]) { bulge(px, py, ICONS[i].c, ICON_R, ICON_AMP * P.icons[i], ICON_LIFT * P.icons[i], tmp); px = tmp[0]; py = tmp[1]; }
    }
    if (P.thumb) {
      const ex = (x - THUMB.c[0]) / THUMB.rx, ey = (y - THUMB.c[1]) / THUMB.ry;
      const r = Math.sqrt(ex * ex + ey * ey);
      if (r < 1) py -= P.thumb * (1 - smooth(THUMB.flat, 1, r));
    }
    if (P.capeAmp) {
      const wc = (1 - smooth(130, 300, x)) * smooth(590, 640, y);
      if (wc > 0) {
        const ph = P.cape - (300 - x) * 0.022;
        py += wc * P.capeAmp * 9 * Math.sin(ph); px += wc * P.capeAmp * 3 * Math.sin(ph + 1.3);
      }
    }
    if (P.breath) {
      const wt = smooth(620, 720, y) * (1 - smooth(950, 1040, y));
      px += (x - 590) * 0.010 * P.breath * wt;
    }
    // đầu: xoay quanh cổ, uốn mềm dần trong dải khăn quàng
    const wh = 1 - smooth(-8, 42, y - (NECK.y0 + (x - NECK.x0) * NECK.slope));
    if (wh > 0) {
      const a = P.headTilt * RAD * wh;
      if (a) {
        const c = Math.cos(a), s = Math.sin(a), dx = px - NECK.pivot[0], dy = py - NECK.pivot[1];
        px = NECK.pivot[0] + dx * c - dy * s; py = NECK.pivot[1] + dx * s + dy * c;
      }
      px += P.headDx * wh; py += (P.headDy - 2.5 * P.breath) * wh;
    }
    return globalXf(px, py, P, o);
  }

  // Khớp vai mềm. Ống tay xoay quanh SHOULDER, riêng phần ống tay khuất dưới đuôi khăn (phần vẽ thêm) thì ở yên với thân:
  // nếu nó cũng xoay cứng theo tay thì khi tay giơ quá ~7° mép khuất tuột khỏi mép dưới của đuôi khăn, hở ra một khe nền.
  // Trọng số tính theo góc nhìn từ vai (độ, thuận chiều kim đồng hồ kể từ hướng +x): bằng 1 trên phần tay nhìn thấy,
  // giảm dần về 0 trong dải SH_SOFT nằm sát mép dưới đuôi khăn, bằng 0 ở phần khuất (mép khuất nằm ở ~143,7°).
  const SH_SOFT = [108, 140];
  function shoulderWeight(dx, dy) {
    let phi = Math.atan2(dy, dx) / RAD;
    if (phi < -90) phi += 360;                                 // -90 … 270
    if (phi <= SH_SOFT[0]) return 1;
    if (phi <= 215) return 1 - smooth(SH_SOFT[0], SH_SOFT[1], phi);
    return smooth(215, 265, phi);                              // phía trên bên trái vai: lớp tay không có gì, chỉ cần liên tục
  }

  function armLocal(x, y, P, o) {
    let dx = x - SHOULDER[0], dy = y - SHOULDER[1];
    const a0 = P.arm * RAD, a1 = a0 ? a0 * shoulderWeight(dx, dy) : 0, c1 = Math.cos(a1), s1 = Math.sin(a1);
    let px = SHOULDER[0] + dx * c1 - dy * s1, py = SHOULDER[1] + dx * s1 + dy * c1;
    if (P.hand) {
      const w2 = smooth(-45, 30, (x - WRIST[0]) * HAND_AX[0] + (y - WRIST[1]) * HAND_AX[1]);
      if (w2 > 0) {
        const c0 = Math.cos(a0), s0 = Math.sin(a0);            // cổ tay nằm trên phần tay xoay trọn góc
        const wx = SHOULDER[0] + (WRIST[0] - SHOULDER[0]) * c0 - (WRIST[1] - SHOULDER[1]) * s0;
        const wy = SHOULDER[1] + (WRIST[0] - SHOULDER[0]) * s0 + (WRIST[1] - SHOULDER[1]) * c0;
        const a2 = P.hand * RAD * w2, c2 = Math.cos(a2), s2 = Math.sin(a2);
        dx = px - wx; dy = py - wy;
        px = wx + dx * c2 - dy * s2; py = wy + dx * s2 + dy * c2;
      }
    }
    o[0] = px; o[1] = py;
    return o;
  }
  function deformArm(x, y, P, o) { armLocal(x, y, P, o); return globalXf(o[0], o[1], P, o); }

  // ---------------------------------------------------------------- WebGL
  const VS = `#version 300 es
in vec2 aPos; in vec2 aUV; uniform vec4 uView; out vec2 vUV;
void main() { vUV = aUV; vec2 p = aPos * uView.xy + uView.zw; gl_Position = vec4(p.x, -p.y, 0.0, 1.0); }`;
  // Miệng khớp tiếng làm ngay trong shader, chính xác tới từng điểm ảnh: khoang miệng (từ môi trên "top" tới môi dưới
  // "bot", theo trục nghiêng của mặt) co lại còn uMouth lần chiều cao, phần cằm bên dưới (dải "relax") giãn bù.
  // Ở đây tính ngược: điểm đang vẽ lấy màu từ điểm nào của ảnh gốc.
  const FS_SRC = `#version 300 es
precision highp float;
in vec2 vUV; uniform sampler2D uTex; uniform float uAlpha; uniform float uBias;
uniform float uShade;   // 1.0 = lớp bóng: màu của ảnh là hệ số nhân lên những gì đã vẽ
uniform vec4 uBox;      // hộp của lớp trên ảnh gốc: x0, y0, rộng, cao
uniform float uMouth;   // 1.0 = miệng như ảnh gốc
out vec4 o;
const vec2 MC = vec2(${MOUTH.c[0].toFixed(1)}, ${MOUTH.c[1].toFixed(1)});
const vec2 MAX = vec2(${MOUTH.cos.toFixed(6)}, ${MOUTH.sin.toFixed(6)});
const float MA = ${MOUTH.a.toFixed(1)}, MTOP = ${MOUTH.top.toFixed(1)}, MDEPTH = ${MOUTH.depth.toFixed(1)}, MRELAX = ${MOUTH.relax.toFixed(1)};
void main() {
  vec2 uv = vUV;
  if (uMouth != 1.0) {
    vec2 p = uBox.xy + vUV * uBox.zw, d = p - MC;
    float s = dot(d, MAX), t2 = dot(d, vec2(-MAX.y, MAX.x));
    float q = 1.0 - (s / MA) * (s / MA);
    if (q > 0.0) {
      float top = MTOP * q, bot = MDEPTH * sqrt(q);
      if (bot > top && t2 > top && t2 < bot + MRELAX) {
        float nb = top + (bot - top) * uMouth;
        float t = t2 <= nb ? top + (t2 - top) / uMouth : bot + (t2 - nb) * MRELAX / (bot + MRELAX - nb);
        uv = (p + (t - t2) * vec2(-MAX.y, MAX.x) - uBox.xy) / uBox.zw;
      }
    }
  }
  vec4 t = texture(uTex, uv, uBias);
  o = uShade > 0.5 ? vec4(t.rgb, 1.0) : t * uAlpha;
}`;

  function compile(gl, type, src) {
    const sh = gl.createShader(type); gl.shaderSource(sh, src); gl.compileShader(sh);
    if (!gl.getShaderParameter(sh, gl.COMPILE_STATUS)) throw new Error('Lỗi shader: ' + gl.getShaderInfoLog(sh));
    return sh;
  }

  function loadImage(src) {
    return new Promise((res, rej) => { const im = new Image(); im.onload = () => res(im); im.onerror = () => rej(new Error('Không nạp được ảnh lớp mascot')); im.src = src; });
  }

  class Layer {
    /** Lưới tam giác phủ hộp box = [x0, y0, x1, y1] (toạ độ ảnh gốc), dán ảnh img lên. */
    constructor(gl, img, box, cell) {
      this.gl = gl; this.box = box;
      const [x0, y0, x1, y1] = box;
      const nx = Math.max(1, Math.ceil((x1 - x0) / cell)), ny = Math.max(1, Math.ceil((y1 - y0) / cell));
      const n = (nx + 1) * (ny + 1);
      this.rest = new Float32Array(n * 2); this.pos = new Float32Array(n * 2);
      const uv = new Float32Array(n * 2);
      let k = 0;
      for (let j = 0; j <= ny; j++) for (let i = 0; i <= nx; i++) {
        const u = i / nx, v = j / ny;
        this.rest[k] = x0 + (x1 - x0) * u; this.rest[k + 1] = y0 + (y1 - y0) * v;
        uv[k] = u; uv[k + 1] = v; k += 2;
      }
      const idx = new Uint32Array(nx * ny * 6);
      k = 0;
      for (let j = 0; j < ny; j++) for (let i = 0; i < nx; i++) {
        const a = j * (nx + 1) + i, b = a + 1, c = a + nx + 1, d = c + 1;
        idx[k++] = a; idx[k++] = b; idx[k++] = c; idx[k++] = b; idx[k++] = d; idx[k++] = c;
      }
      this.count = idx.length;
      this.vao = gl.createVertexArray(); gl.bindVertexArray(this.vao);
      this.pbuf = gl.createBuffer(); gl.bindBuffer(gl.ARRAY_BUFFER, this.pbuf); gl.bufferData(gl.ARRAY_BUFFER, this.pos, gl.DYNAMIC_DRAW);
      gl.enableVertexAttribArray(0); gl.vertexAttribPointer(0, 2, gl.FLOAT, false, 0, 0);
      const ub = gl.createBuffer(); gl.bindBuffer(gl.ARRAY_BUFFER, ub); gl.bufferData(gl.ARRAY_BUFFER, uv, gl.STATIC_DRAW);
      gl.enableVertexAttribArray(1); gl.vertexAttribPointer(1, 2, gl.FLOAT, false, 0, 0);
      const ib = gl.createBuffer(); gl.bindBuffer(gl.ELEMENT_ARRAY_BUFFER, ib); gl.bufferData(gl.ELEMENT_ARRAY_BUFFER, idx, gl.STATIC_DRAW);
      gl.bindVertexArray(null);
      // ảnh: nhân sẵn alpha để lọc mép không bị viền
      this.tex = gl.createTexture(); gl.bindTexture(gl.TEXTURE_2D, this.tex);
      gl.pixelStorei(gl.UNPACK_PREMULTIPLY_ALPHA_WEBGL, true);
      gl.pixelStorei(gl.UNPACK_COLORSPACE_CONVERSION_WEBGL, gl.NONE);
      gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, img);
      gl.generateMipmap(gl.TEXTURE_2D);
      gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR_MIPMAP_LINEAR);
      gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);
      gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
      gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
      const an = gl.getExtension('EXT_texture_filter_anisotropic');
      if (an) gl.texParameterf(gl.TEXTURE_2D, an.TEXTURE_MAX_ANISOTROPY_EXT, Math.min(8, gl.getParameter(an.MAX_TEXTURE_MAX_ANISOTROPY_EXT)));
    }
    /** u: vị trí các uniform; mouth: hệ số co của khoang miệng (chỉ các lớp nằm trên mặt mới khác 1). */
    draw(fn, P, u, alpha, mouth) {
      const gl = this.gl, r = this.rest, p = this.pos, o = [0, 0], b = this.box;
      for (let i = 0; i < r.length; i += 2) { fn(r[i], r[i + 1], P, o); p[i] = o[0]; p[i + 1] = o[1]; }
      gl.bindVertexArray(this.vao);
      gl.bindBuffer(gl.ARRAY_BUFFER, this.pbuf); gl.bufferSubData(gl.ARRAY_BUFFER, 0, p);
      gl.bindTexture(gl.TEXTURE_2D, this.tex);
      gl.uniform1f(u.alpha, alpha);
      gl.uniform1f(u.mouth, mouth == null ? 1 : mouth);
      gl.uniform4f(u.box, b[0], b[1], b[2] - b[0], b[3] - b[1]);
      gl.drawElements(gl.TRIANGLES, this.count, gl.UNSIGNED_INT, 0);
    }
  }

  class MascotRig {
    static async create(canvas, opts) {
      const D = root.MASCOT_LAYERS;
      if (!D) throw new Error('Thiếu assets/mascot/layers.js');
      const names = ['body', 'arm', 'shade', 'occ', 'spark', 'eyeL_closed', 'eyeL_happy', 'eyeR_closed', 'eyeR_happy'];
      const imgs = {};
      await Promise.all(names.map(async (n) => { imgs[n] = await loadImage(D.images[n]); }));
      return new MascotRig(canvas, D, imgs, opts || {});
    }

    constructor(canvas, D, imgs, opts) {
      this.canvas = canvas; this.D = D;
      this.ratio = opts.ratio || 1;                             // số điểm ảnh vẽ trên mỗi px CSS
      const gl = canvas.getContext('webgl2', { alpha: true, premultipliedAlpha: true, antialias: false, preserveDrawingBuffer: true });
      if (!gl) throw new Error('Trình duyệt không hỗ trợ WebGL2');
      this.gl = gl;
      const prog = gl.createProgram();
      gl.attachShader(prog, compile(gl, gl.VERTEX_SHADER, VS)); gl.attachShader(prog, compile(gl, gl.FRAGMENT_SHADER, FS_SRC));
      gl.bindAttribLocation(prog, 0, 'aPos'); gl.bindAttribLocation(prog, 1, 'aUV');
      gl.linkProgram(prog);
      if (!gl.getProgramParameter(prog, gl.LINK_STATUS)) throw new Error('Lỗi liên kết shader: ' + gl.getProgramInfoLog(prog));
      this.prog = prog;
      this.u = {};
      for (const n of ['View', 'Alpha', 'Bias', 'Box', 'Mouth', 'Shade']) this.u[n.toLowerCase()] = gl.getUniformLocation(prog, 'u' + n);
      const B = D.boxes;
      this.layers = {
        body: new Layer(gl, imgs.body, B.body, 5),
        arm: new Layer(gl, imgs.arm, B.arm, 3),                 // lưới mau hơn: khớp vai mềm đổi trọng số rất nhanh quanh SHOULDER
        shade: new Layer(gl, imgs.shade, B.shade, 5),
        occ: new Layer(gl, imgs.occ, B.occ, 5),
        eyeL_closed: new Layer(gl, imgs.eyeL_closed, D.eyes.L.box, 6), eyeL_happy: new Layer(gl, imgs.eyeL_happy, D.eyes.L.box, 6),
        eyeR_closed: new Layer(gl, imgs.eyeR_closed, D.eyes.R.box, 6), eyeR_happy: new Layer(gl, imgs.eyeR_happy, D.eyes.R.box, 6),
      };
      // mỗi nét lấp lánh là một ô riêng trong ảnh spark (s.uv = ô của nét: u0, v0, u1, v1); s.box = chỗ của nét trên ảnh gốc
      this.strokes = D.strokes.map((s) => {
        const L = new Layer(gl, imgs.spark, s.box, 1e9);
        const [u0, v0, u1, v1] = s.uv;
        const uv = new Float32Array([u0, v0, u1, v0, u0, v1, u1, v1]);
        gl.bindVertexArray(L.vao); const ub = gl.createBuffer(); gl.bindBuffer(gl.ARRAY_BUFFER, ub); gl.bufferData(gl.ARRAY_BUFFER, uv, gl.STATIC_DRAW);
        gl.enableVertexAttribArray(1); gl.vertexAttribPointer(1, 2, gl.FLOAT, false, 0, 0); gl.bindVertexArray(null);
        return { L, base: s.base };
      });
      this.pose = Object.assign({}, REST); this.view = { scale: 1, x: 0, y: 0 };
    }

    /** Vẽ một khung hình. view: ảnh gốc -> px CSS của canvas (x' = x * scale + view.x). */
    draw(pose, view) {
      const gl = this.gl, cv = this.canvas;
      const P = Object.assign({}, REST, pose); P.icons = P.icons || REST.icons; P.spark = P.spark || REST.spark;
      this.pose = P; this.view = view;
      const W = Math.round(cv.clientWidth * this.ratio), H = Math.round(cv.clientHeight * this.ratio);
      if (cv.width !== W || cv.height !== H) { cv.width = W; cv.height = H; }
      gl.viewport(0, 0, W, H);
      gl.clearColor(0, 0, 0, 0); gl.clear(gl.COLOR_BUFFER_BIT);
      if (P.alpha <= 0 || P.sx <= 0.002 || P.sy <= 0.002) return;
      gl.useProgram(this.prog);
      gl.enable(gl.BLEND); gl.blendFunc(gl.ONE, gl.ONE_MINUS_SRC_ALPHA);
      const cw = cv.clientWidth, ch = cv.clientHeight;
      gl.uniform4f(this.u.view, (2 * view.scale) / cw, (2 * view.scale) / ch, (2 * view.x) / cw - 1, (2 * view.y) / ch - 1);
      gl.uniform1f(this.u.bias, -0.35);
      gl.uniform1f(this.u.shade, 0);
      const Ls = this.layers, ua = this.u;
      const km = MOUTH.kMin + (1 - MOUTH.kMin) * clamp(P.mouth, 0, 1.3);
      Ls.body.draw(deformBody, P, ua, P.alpha, km);
      if (P.eyeL > 0.01) Ls['eyeL_' + (P.eyeLStyle === 'happy' ? 'happy' : 'closed')].draw(deformBody, P, ua, P.alpha * clamp(P.eyeL), km);
      if (P.eyeR > 0.01) Ls['eyeR_' + (P.eyeRStyle === 'happy' ? 'happy' : 'closed')].draw(deformBody, P, ua, P.alpha * clamp(P.eyeR), km);
      Ls.arm.draw(deformArm, P, ua, P.alpha);
      // bóng của khăn / nẹp vai: nhân màu lên phần đã vẽ (alpha giữ nguyên), biến dạng theo thân chứ không theo tay
      gl.blendFuncSeparate(gl.ZERO, gl.SRC_COLOR, gl.ZERO, gl.ONE);
      gl.uniform1f(ua.shade, 1);
      Ls.shade.draw(deformBody, P, ua, 1);
      gl.uniform1f(ua.shade, 0);
      gl.blendFunc(gl.ONE, gl.ONE_MINUS_SRC_ALPHA);
      Ls.occ.draw(deformBody, P, ua, P.alpha);
      // nét lấp lánh: bung ra từ đầu ngón cái, đi theo bàn tay
      const O = this.D.sparkOrigin, h = [0, 0];
      armLocal(THUMB_TIP[0], THUMB_TIP[1], P, h);
      const hx = (h[0] - THUMB_TIP[0]) * 0.85, hy = (h[1] - THUMB_TIP[1]) * 0.85;
      this.strokes.forEach((s, i) => {
        const k = P.spark[i];
        if (k <= 0.01) return;
        const bx = O[0] + (s.base[0] - O[0]) * (0.45 + 0.55 * k), by = O[1] + (s.base[1] - O[1]) * (0.45 + 0.55 * k);
        s.L.draw((x, y, PP, o) => globalXf(bx + (x - s.base[0]) * k + hx, by + (y - s.base[1]) * k + hy, PP, o), P, ua, P.alpha * clamp(k * 2.5));
      });
    }

    /** Vị trí trên canvas (px CSS) của một điểm ảnh gốc ở tư thế vừa vẽ. layer: 'body' hoặc 'arm'. */
    project(x, y, layer) {
      const o = [0, 0];
      (layer === 'arm' ? deformArm : deformBody)(x, y, this.pose, o);
      return [o[0] * this.view.scale + this.view.x, o[1] * this.view.scale + this.view.y];
    }
  }
  MascotRig.REST = REST;
  MascotRig.POINTS = { feet: FEET, heart: HEART_POINT, icons: ICONS.map((i) => i.c), thumbTip: THUMB_TIP, mouth: MOUTH.c, size: [1254, 1254] };
  root.MascotRig = MascotRig;
})(typeof window !== 'undefined' ? window : globalThis);
