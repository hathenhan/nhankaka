/*
 * Toshi — mascot thương hiệu Toshiko.
 * Một nguồn vẽ duy nhất (SVG thuần, không phụ thuộc thư viện) dùng cho:
 *   - ảnh tĩnh (SVG / PNG), bảng giới thiệu mascot
 *   - hoạt hình (mỗi khung hình gọi Toshi.svg(pose) với thông số tư thế khác nhau)
 * Dùng được trong trình duyệt (window.Toshi) và Node (require).
 */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) module.exports = factory();
  else root.Toshi = factory();
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  // ---- Bảng màu: lấy đúng token trong "Toshiko Brand Kit" ----
  //   toshiko-purple #5B2982 · purple-deep #3E1A5C · purple-tint #F1EAF7 · hairline #E2D8EC · ink #24132F
  //   toshiko-gold #FBB61B · gold-light #FFCC60 · gold-deep #EAA222 (gradient vàng 135°: light 0% -> gold 55% -> deep 100%)
  // Màu ngoài bảng chỉ có: sắc tím sáng để tạo khối (purpleLight/purpleHi) và chút hồng ở má, mũi, lưỡi.
  const C = {
    purple: '#5B2982',      // toshiko-purple: thân, đầu, tay
    purpleLight: '#7D3BB0', // sắc sáng của tím chủ đạo (vùng bắt sáng)
    purpleHi: '#8D45C4',
    purpleDark: '#3E1A5C',  // purple-deep: vùng tối
    ink: '#24132F',         // ink: viền, mắt
    lav: '#F1EAF7',         // purple-tint: mặt, bụng
    lavShade: '#E2D8EC',    // hairline
    gold: '#FBB61B',        // toshiko-gold
    goldLight: '#FFCC60',   // gold-light
    goldDark: '#EAA222',    // gold-deep
    pink: '#FF8DB5',        // má hồng (màu riêng của mascot)
    nose: '#FF6F9F',
    white: '#FFFFFF',
  };

  const VIEW = { x: 0, y: 0, w: 1000, h: 1100 };
  const GROUND = 1022;      // đường chân
  const OUT = 9;            // độ dày viền

  // ---- Tư thế mặc định: dáng "mèo vẫy" (maneki-neko), tay vàng giơ chào ----
  const DEFAULT = {
    squashX: 1, squashY: 1, lean: 0, dx: 0, dy: 0,
    headTilt: 0, headDx: 0, headDy: 0,
    earL: 0, earR: 0,
    eyeL: 1, eyeR: 1, happyL: false, happyR: false, lookX: 0, lookY: 0,
    mouth: 0, blush: 1,
    // tay: angle = độ, 0 là buông thẳng xuống, dương là giơ ra ngoài / lên trên
    armA: { sx: 110, sy: 690, angle: 9, len: 150, bend: 0, pads: false, front: false, pawAng: null, scale: 1 },  // tay bên trái người xem
    armB: { sx: 142, sy: 716, angle: 137, len: 286, bend: 104, pads: true, front: true, pawAng: 14, scale: 1.08 },   // tay bên phải người xem (giơ chào)
    tail: 0,
    starDy: 0, starRot: 0, starScale: 1, starGlow: 0, sparkle: 1,
    pendant: 0,
    cushion: false, cushionSquash: 0, shadow: true, showTail: true,
  };

  const r1 = (n) => Math.round(n * 10) / 10;
  const rad = (d) => (d * Math.PI) / 180;

  // Ngôi sao 4 cánh (cạnh lõm) — lấy từ biểu tượng logo Toshiko
  function star4(cx, cy, R, k) {
    const q = R * (k == null ? 0.2 : k);
    return `M${r1(cx)} ${r1(cy - R)}Q${r1(cx + q)} ${r1(cy - q)} ${r1(cx + R)} ${r1(cy)}Q${r1(cx + q)} ${r1(cy + q)} ${r1(cx)} ${r1(cy + R)}Q${r1(cx - q)} ${r1(cy + q)} ${r1(cx - R)} ${r1(cy)}Q${r1(cx - q)} ${r1(cy - q)} ${r1(cx)} ${r1(cy - R)}Z`;
  }

  function merge(base, over) {
    const out = Object.assign({}, base, over || {});
    out.armA = Object.assign({}, base.armA, (over && over.armA) || {});
    out.armB = Object.assign({}, base.armB, (over && over.armB) || {});
    return out;
  }

  function defs(u) {
    return `<defs>
<radialGradient id="${u}gBody" cx="0.36" cy="0.2" r="0.95"><stop offset="0" stop-color="${C.purpleLight}"/><stop offset="0.5" stop-color="${C.purple}"/><stop offset="1" stop-color="${C.purpleDark}"/></radialGradient>
<radialGradient id="${u}gHead" cx="0.34" cy="0.16" r="0.95"><stop offset="0" stop-color="${C.purpleHi}"/><stop offset="0.42" stop-color="${C.purple}"/><stop offset="1" stop-color="${C.purpleDark}"/></radialGradient>
<linearGradient id="${u}gLav" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#FFFFFF"/><stop offset="0.6" stop-color="${C.lav}"/><stop offset="1" stop-color="${C.lavShade}"/></linearGradient>
<linearGradient id="${u}gGold" x1="0.15" y1="0.05" x2="0.85" y2="0.95"><stop offset="0" stop-color="${C.goldLight}"/><stop offset="0.55" stop-color="${C.gold}"/><stop offset="1" stop-color="${C.goldDark}"/></linearGradient>
<linearGradient id="${u}gEye" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="${C.ink}"/><stop offset="0.55" stop-color="#2F1845"/><stop offset="1" stop-color="#6A2F96"/></linearGradient>
<radialGradient id="${u}gGlow" cx="0.5" cy="0.5" r="0.5"><stop offset="0" stop-color="#FFE3A1" stop-opacity="0.95"/><stop offset="0.45" stop-color="${C.gold}" stop-opacity="0.38"/><stop offset="1" stop-color="${C.gold}" stop-opacity="0"/></radialGradient>
<linearGradient id="${u}gCush" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#4A2070"/><stop offset="1" stop-color="#2A1240"/></linearGradient>
<clipPath id="${u}cBody"><path d="${BODY}"/></clipPath>
<clipPath id="${u}cHead"><path d="${HEAD}"/></clipPath>
</defs>`;
  }

  // ---- Hình khối chính ----
  const HEAD = 'M500 212C668 212 798 312 798 452C798 592 668 658 500 658C332 658 202 592 202 452C202 312 332 212 500 212Z';
  const BODY = 'M500 612C650 612 728 730 728 862C728 962 640 1004 500 1004C360 1004 272 962 272 862C272 730 350 612 500 612Z';
  // Mặt nạ hình trái tim: hai thùy + chữ V ở giữa trán (nhắc lại khối "hai đỉnh" của logo, và chữ Tâm trong "Tận tâm")
  const MASK = 'M500 366C516 328 572 312 634 322C716 336 766 402 766 478C766 582 662 642 500 642C338 642 234 582 234 478C234 402 284 336 366 322C428 312 484 328 500 366Z';
  const EAR = 'M214 408C206 328 212 240 228 190Q241 150 280 170C326 194 376 224 412 246Z';
  const EAR_IN = 'M254 350C250 300 254 250 264 220Q271 200 293 211C318 224 346 242 368 258Z';

  function ear(u, side, rot) {
    // side: -1 trái, +1 phải (lật gương qua trục x=500)
    const flip = side > 0 ? 'translate(1000 0) scale(-1 1)' : '';
    const pivot = '332 316';
    return `<g transform="${flip}"><g transform="rotate(${r1(rot)} ${pivot})">` +
      `<path d="${EAR}" fill="url(#${u}gHead)" stroke="${C.ink}" stroke-width="${OUT}" stroke-linejoin="round"/>` +
      `<path d="${EAR_IN}" fill="url(#${u}gGold)" stroke="${C.ink}" stroke-width="6" stroke-linejoin="round"/>` +
      `</g></g>`;
  }

  function eye(u, cx, cy, open, happy, lookX, lookY) {
    if (happy) {
      // mắt cười ^ ^
      return `<path d="M${cx - 40} ${cy + 12}Q${cx} ${cy - 40} ${cx + 40} ${cy + 12}" fill="none" stroke="${C.ink}" stroke-width="13" stroke-linecap="round"/>`;
    }
    const o = Math.max(0, Math.min(1, open));
    if (o < 0.14) {
      return `<path d="M${cx - 40} ${cy + 4}Q${cx} ${cy + 22} ${cx + 40} ${cy + 4}" fill="none" stroke="${C.ink}" stroke-width="12" stroke-linecap="round"/>`;
    }
    const lx = lookX * 7, ly = lookY * 6;
    const hx = cx - 13 + lx, hy = cy - 17 + ly;
    return `<g transform="translate(${cx} ${cy}) scale(1 ${r1(o)}) translate(${-cx} ${-cy})">` +
      `<ellipse cx="${cx}" cy="${cy}" rx="43" ry="53" fill="url(#${u}gEye)"/>` +
      `<path d="${star4(hx, hy, 19, 0.3)}" fill="${C.white}"/>` +
      `<circle cx="${r1(cx + 15 + lx)}" cy="${r1(cy + 20 + ly)}" r="7.5" fill="${C.white}" opacity="0.92"/>` +
      `<ellipse cx="${cx}" cy="${cy + 33}" rx="20" ry="8" fill="#B583D9" opacity="0.5"/>` +
      `</g>`;
  }

  function mouth(u, open) {
    const o = Math.max(0, Math.min(1, open));
    const W = 'M456 549C470 569 500 562 500 541C500 562 530 569 544 549';   // miệng mèo "ω"
    let s = '';
    if (o > 0.04) {
      // miệng mở: treo ngay dưới đường "ω", sâu dần theo độ mở
      const d = 16 + 64 * o;
      const B = r1(549 + d);
      const low = 549 + 0.75 * d;
      const ry = Math.min(11, 0.2 * d);
      s += `<clipPath id="${u}cMouth"><path d="${W}C544 ${B} 456 ${B} 456 549Z"/></clipPath>`;
      s += `<path d="${W}C544 ${B} 456 ${B} 456 549Z" fill="#74194F"/>`;
      if (o > 0.22) s += `<ellipse cx="500" cy="${r1(low - ry + 3)}" rx="${r1(15 + 7 * o)}" ry="${r1(ry)}" fill="#FF7FA6" clip-path="url(#${u}cMouth)"/>`;
      s += `<path d="M544 549C544 ${B} 456 ${B} 456 549" fill="none" stroke="${C.ink}" stroke-width="6.5" stroke-linecap="round"/>`;
    }
    s += `<path d="${W}" fill="none" stroke="${C.ink}" stroke-width="7" stroke-linecap="round" stroke-linejoin="round"/>`;
    return s;
  }

  function paw(u, id, x, y, ang, pads, scale) {
    const s = scale == null ? 1 : scale;
    // gradient riêng, xoay ngược lại để hướng sáng luôn từ trên-trái
    let g = `<linearGradient id="${u}gP${id}" x1="0.15" y1="0.05" x2="0.85" y2="0.95" gradientTransform="rotate(${r1(-ang)} 0.5 0.5)"><stop offset="0" stop-color="${C.goldLight}"/><stop offset="0.55" stop-color="${C.gold}"/><stop offset="1" stop-color="${C.goldDark}"/></linearGradient>`;
    g += `<g transform="translate(${r1(x)} ${r1(y)}) rotate(${r1(ang)}) scale(${r1(s * 100) / 100})">`;
    g += `<path d="M0 -58C38 -58 66 -32 66 2C66 38 38 58 0 58C-38 58 -66 38 -66 2C-66 -32 -38 -58 0 -58Z" fill="url(#${u}gP${id})" stroke="${C.ink}" stroke-width="${OUT}" stroke-linejoin="round"/>`;
    if (pads) {
      // đệm thịt: 3 hạt đậu + đệm giữa hình ngôi sao 4 cánh của logo
      g += `<ellipse cx="-33" cy="-21" rx="11" ry="13" transform="rotate(-24 -33 -21)" fill="${C.purple}"/>`;
      g += `<ellipse cx="0" cy="-34" rx="11.5" ry="13.5" fill="${C.purple}"/>`;
      g += `<ellipse cx="33" cy="-21" rx="11" ry="13" transform="rotate(24 33 -21)" fill="${C.purple}"/>`;
      g += `<path d="${star4(0, 16, 27, 0.34)}" fill="${C.purple}" stroke="${C.purple}" stroke-width="5" stroke-linejoin="round"/>`;
    } else {
      g += `<path d="M-21 -55L-18 -30M21 -55L18 -30" fill="none" stroke="${C.ink}" stroke-width="6" stroke-linecap="round"/>`;
    }
    return g + '</g>';
  }

  function arm(u, side, a) {
    // side: -1 = bên trái người xem, +1 = bên phải người xem.
    // Cánh tay là một đường cong (vai -> khuỷu -> cổ tay); bend = độ cong khuỷu tay (dương: khuỷu đưa ra ngoài)
    const S = { x: 500 + side * a.sx, y: a.sy };
    const t = rad(a.angle);
    const d = { x: side * Math.sin(t), y: Math.cos(t) };
    const W = { x: S.x + a.len * d.x, y: S.y + a.len * d.y };
    const n = { x: side * -d.y, y: side * d.x };
    const b = a.bend || 0;
    const E = { x: (S.x + W.x) / 2 + n.x * b, y: (S.y + W.y) / 2 + n.y * b };
    const w = 82;
    const dPath = `M${r1(S.x)} ${r1(S.y)}Q${r1(E.x)} ${r1(E.y)} ${r1(W.x)} ${r1(W.y)}`;
    const limb = `<path d="${dPath}" fill="none" stroke="${C.ink}" stroke-width="${w + 2 * OUT}" stroke-linecap="round"/>` +
      `<path d="${dPath}" fill="none" stroke="${C.purple}" stroke-width="${w}" stroke-linecap="round"/>`;
    // hướng bàn tay: mặc định ngón hướng theo đoạn cuối cánh tay
    const dirDeg = (Math.atan2(W.x - E.x, -(W.y - E.y)) * 180) / Math.PI;
    const pa = a.pawAng == null ? dirDeg : side * a.pawAng;
    return { limb, paw: paw(u, side < 0 ? 'A' : 'B', W.x, W.y, pa, a.pads, a.scale), W };
  }

  function tail(u, sw) {
    // đuôi cong bên trái người xem, chóp vàng; sw = góc vẫy (độ)
    const base = { x: 318, y: 948 };
    const P = [[318, 948], [196, 986], [112, 902], [150, 800]];
    const a = rad(sw);
    const rot = (p, k) => {
      const ang = a * k; const dx = p[0] - base.x, dy = p[1] - base.y;
      return [base.x + dx * Math.cos(ang) - dy * Math.sin(ang), base.y + dx * Math.sin(ang) + dy * Math.cos(ang)];
    };
    const Q = [P[0], rot(P[1], 0.35), rot(P[2], 0.8), rot(P[3], 1.25)];
    const d = `M${r1(Q[0][0])} ${r1(Q[0][1])}C${r1(Q[1][0])} ${r1(Q[1][1])} ${r1(Q[2][0])} ${r1(Q[2][1])} ${r1(Q[3][0])} ${r1(Q[3][1])}`;
    // điểm chia chóp vàng (t = 0.74) theo de Casteljau
    const tt = 0.74; const L = (p, q, t) => [p[0] + (q[0] - p[0]) * t, p[1] + (q[1] - p[1]) * t];
    const a1 = L(Q[0], Q[1], tt), b1 = L(Q[1], Q[2], tt), c1 = L(Q[2], Q[3], tt);
    const a2 = L(a1, b1, tt), b2 = L(b1, c1, tt); const m = L(a2, b2, tt);
    const dTip = `M${r1(m[0])} ${r1(m[1])}C${r1(b2[0])} ${r1(b2[1])} ${r1(c1[0])} ${r1(c1[1])} ${r1(Q[3][0])} ${r1(Q[3][1])}`;
    // nửa mặt phẳng phía chóp để cắt đầu bo tròn của đoạn vàng
    const tx = b2[0] - a2[0], ty = b2[1] - a2[1]; const tl = Math.hypot(tx, ty) || 1; const ux = tx / tl, uy = ty / tl; const nx = -uy, ny = ux;
    const B = 400; const pt = (f, s) => `${r1(m[0] + ux * f + nx * s)} ${r1(m[1] + uy * f + ny * s)}`;
    const W = 64;
    return `<path d="${d}" fill="none" stroke="${C.ink}" stroke-width="${W + 2 * OUT}" stroke-linecap="round"/>` +
      `<path d="${d}" fill="none" stroke="${C.purple}" stroke-width="${W}" stroke-linecap="round"/>` +
      `<clipPath id="${u}cTail"><path d="M${pt(0, -B)}L${pt(B, -B)}L${pt(B, B)}L${pt(0, B)}Z"/></clipPath>` +
      `<g clip-path="url(#${u}cTail)"><path d="${dTip}" fill="none" stroke="${C.gold}" stroke-width="${W}" stroke-linecap="round"/></g>` +
      `<path d="M${pt(0, -W / 2)}L${pt(0, W / 2)}" stroke="${C.ink}" stroke-width="7" stroke-linecap="butt"/>`;
  }

  function cushion(u, sq) {
    // đệm ngồi kiểu Nhật (zabuton) nhung tím viền vàng; sq = độ lún (0..1) khi Toshi đáp xuống
    const k = sq || 0;
    const top = 962 + 16 * k, wx = 14 * k;
    const L = 178 - wx, R = 822 + wx;
    return `<g>` +
      `<path d="M${L} 1014C${L} ${top + 12} ${L + 44} ${top} ${L + 114} ${top}L${R - 114} ${top}C${R - 44} ${top} ${R} ${top + 12} ${R} 1014C${R} 1056 ${R - 40} 1074 ${R - 114} 1074L${L + 114} 1074C${L + 40} 1074 ${L} 1056 ${L} 1014Z" fill="url(#${u}gCush)" stroke="${C.ink}" stroke-width="${OUT}" stroke-linejoin="round"/>` +
      `<path d="M${L + 40} ${top + 22}C${L + 150} ${top + 8} ${R - 150} ${top + 8} ${R - 40} ${top + 22}" fill="none" stroke="#9A63C8" stroke-width="9" stroke-linecap="round" opacity="0.55"/>` +
      `<path d="M${L + 14} 1026C${L + 150} 1050 ${R - 150} 1050 ${R - 14} 1026" fill="none" stroke="${C.gold}" stroke-width="9" stroke-linecap="round"/>` +
      [L - 2, R + 2].map((x) => `<path d="M${x} 1030L${x - 9} 1066M${x} 1030L${x + 9} 1066M${x} 1030L${x} 1070" stroke="${C.goldDark}" stroke-width="6" stroke-linecap="round"/><circle cx="${x}" cy="1026" r="14" fill="url(#${u}gGold)" stroke="${C.ink}" stroke-width="6"/>`).join('') +
      `</g>`;
  }

  // ---- Vẽ toàn bộ nhân vật: trả về nội dung bên trong <svg> ----
  function render(pose, opts) {
    const p = merge(DEFAULT, pose);
    const u = (opts && opts.uid) || 't';
    let s = defs(u);

    if (p.shadow) {
      // bóng đổ: nhỏ và nhạt dần khi Toshi nhảy lên cao
      const lift = Math.max(0, Math.min(1, -p.dy / 420));
      const sw = (p.cushion ? 372 : 300) * (0.9 + 0.1 * p.squashX) * (1 - 0.3 * lift);
      s += `<ellipse cx="${r1(500 + p.dx * 0.6)}" cy="${p.cushion ? 1078 : GROUND + 14}" rx="${r1(sw)}" ry="${p.cushion ? 20 : 26}" fill="${C.ink}" opacity="${r1((0.15 - 0.07 * lift) * 100) / 100}"/>`;
    }
    if (p.cushion) s += cushion(u, p.cushionSquash);

    // toàn thân: co giãn quanh điểm chân + nghiêng
    s += `<g transform="translate(${r1(p.dx)} ${r1(p.dy)}) translate(500 ${GROUND}) rotate(${r1(p.lean)}) scale(${r1(p.squashX * 1000) / 1000} ${r1(p.squashY * 1000) / 1000}) translate(-500 ${-GROUND})">`;

    if (p.showTail) s += tail(u, p.tail);

    // thân
    s += `<path d="${BODY}" fill="url(#${u}gBody)" stroke="${C.ink}" stroke-width="${OUT}" stroke-linejoin="round"/>`;
    s += `<g clip-path="url(#${u}cBody)">`;
    s += `<ellipse cx="500" cy="872" rx="152" ry="134" fill="url(#${u}gLav)"/>`;
    s += `<ellipse cx="500" cy="664" rx="214" ry="62" fill="${C.ink}" opacity="0.3"/>`;            // bóng cằm
    s += `<path d="M318 690Q500 782 682 690" fill="none" stroke="${C.ink}" stroke-width="${30 + 2 * 7}" stroke-linecap="round"/>`;
    s += `<path d="M318 690Q500 782 682 690" fill="none" stroke="url(#${u}gGold)" stroke-width="30" stroke-linecap="round"/>`;
    s += `</g>`;
    // chân vàng
    for (const fx of [402, 598]) {
      s += `<ellipse cx="${fx}" cy="984" rx="80" ry="40" fill="url(#${u}gGold)" stroke="${C.ink}" stroke-width="${OUT}"/>`;
      s += `<path d="M${fx - 22} 952L${fx - 20} 974M${fx + 22} 952L${fx + 20} 974" fill="none" stroke="${C.ink}" stroke-width="6" stroke-linecap="round"/>`;
    }
    // mặt dây chuyền hình thoi (viên "kim cương" trong logo)
    s += `<g transform="rotate(${r1(p.pendant)} 500 742)">` +
      `<path d="M500 738L536 776L500 814L464 776Z" fill="url(#${u}gGold)" stroke="${C.ink}" stroke-width="7" stroke-linejoin="round"/>` +
      `<path d="M500 750L512 776L500 802L488 776Z" fill="${C.white}" opacity="0.4"/>` +
      `</g>`;

    const aA = arm(u, -1, p.armA), aB = arm(u, 1, p.armB);
    s += aA.limb + aB.limb;
    if (!p.armA.front) s += aA.paw;
    if (!p.armB.front) s += aB.paw;

    // đầu
    s += `<g transform="translate(${r1(p.headDx)} ${r1(p.headDy)}) rotate(${r1(p.headTilt)} 500 650)">`;
    s += ear(u, -1, p.earL) + ear(u, 1, p.earR);
    s += `<path d="${HEAD}" fill="url(#${u}gHead)" stroke="${C.ink}" stroke-width="${OUT}" stroke-linejoin="round"/>`;
    s += `<g clip-path="url(#${u}cHead)"><ellipse cx="350" cy="284" rx="74" ry="29" transform="rotate(-27 350 284)" fill="${C.white}" opacity="0.13"/></g>`;
    s += `<path d="${MASK}" fill="url(#${u}gLav)"/>`;
    if (p.blush > 0) {
      s += `<ellipse cx="314" cy="552" rx="40" ry="24" fill="${C.pink}" opacity="${r1(0.62 * p.blush * 100) / 100}"/>`;
      s += `<ellipse cx="686" cy="552" rx="40" ry="24" fill="${C.pink}" opacity="${r1(0.62 * p.blush * 100) / 100}"/>`;
    }
    s += eye(u, 392, 478, p.eyeL, p.happyL, p.lookX, p.lookY);
    s += eye(u, 608, 478, p.eyeR, p.happyR, p.lookX, p.lookY);
    s += `<path d="M483 520Q500 512 517 520Q516 535 500 542Q484 535 483 520Z" fill="${C.nose}" stroke="${C.ink}" stroke-width="5" stroke-linejoin="round"/>`;
    s += mouth(u, p.mouth);
    s += `</g>`;

    if (p.armA.front) s += aA.paw;
    if (p.armB.front) s += aB.paw;

    // ngôi sao 4 cánh lơ lửng giữa hai tai (đỉnh của biểu tượng logo)
    const sx = 500 + p.headDx * 0.6, sy = 116 + p.starDy + p.headDy * 0.6;
    if (p.starScale > 0.01) {
      s += `<g transform="translate(${r1(sx)} ${r1(sy)}) rotate(${r1(p.starRot)}) scale(${r1(p.starScale * 100) / 100})">`;
      if (p.starGlow > 0) s += `<circle r="150" fill="url(#${u}gGlow)" opacity="${r1(p.starGlow * 100) / 100}"/>`;
      s += `<path d="${star4(0, 0, 68, 0.22)}" fill="url(#${u}gGold)" stroke="${C.ink}" stroke-width="${OUT}" stroke-linejoin="round"/>`;
      s += `<path d="${star4(-12, -14, 20, 0.3)}" fill="${C.white}" opacity="0.75"/>`;
      s += `</g>`;
      if (p.sparkle > 0) {
        s += `<g opacity="${r1(p.sparkle * 100) / 100}">` +
          `<path d="${star4(sx - 104, sy - 34, 17, 0.2)}" fill="${C.gold}" stroke="${C.ink}" stroke-width="5" stroke-linejoin="round"/>` +
          `<path d="${star4(sx + 98, sy + 30, 12, 0.2)}" fill="${C.gold}" stroke="${C.ink}" stroke-width="4.5" stroke-linejoin="round"/>` +
          `</g>`;
      }
    }
    s += `</g>`;
    return s;
  }

  function svg(pose, opts) {
    const o = opts || {};
    const vb = o.viewBox || `${VIEW.x} ${VIEW.y} ${VIEW.w} ${VIEW.h}`;
    const size = o.width ? ` width="${o.width}"` + (o.height ? ` height="${o.height}"` : '') : '';
    const label = o.label === false ? ' aria-hidden="true"' : ` role="img" aria-label="${o.label || 'Toshi – mascot của Toshiko'}"`;
    return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="${vb}"${size}${label}>${render(pose, o)}</svg>`;
  }

  // ---- Một số tư thế / biểu cảm dựng sẵn ----
  const REST_B = { sx: 110, sy: 690, angle: 9, len: 150, bend: 0, pads: false, front: false, pawAng: null, scale: 1 };
  const UP_A = { sx: 142, sy: 716, angle: 137, len: 286, bend: 104, pads: true, front: true, pawAng: 14, scale: 1.08 };
  const KNEAD = { sx: 138, sy: 706, angle: -21, len: 160, bend: 0, pads: true, front: false, pawAng: 0, scale: 0.96 };
  const POSES = {
    chao: {},                                                                   // vẫy chào (mặc định)
    cuoi: { happyL: true, happyR: true, mouth: 0.75 },                          // cười tít mắt
    nhay: { happyR: true, mouth: 0.55, headTilt: 5 },                           // nháy mắt
    thuGian: { happyL: true, happyR: true, mouth: 0.1, headTilt: -4, armB: REST_B },   // thư giãn
    matXa: { mouth: 0.4, armA: KNEAD, armB: KNEAD },                            // "nhào bột" mát-xa
    haiTay: { happyL: true, happyR: true, mouth: 0.9, armA: UP_A },             // giơ hai tay ăn mừng
  };

  return { C, VIEW, GROUND, DEFAULT, POSES, star4, render, svg, merge };
});
