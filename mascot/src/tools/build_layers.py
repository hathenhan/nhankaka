#!/usr/bin/env python3
"""Tách ảnh mascot gốc thành các lớp cho bộ khung chuyển động (mascot_rig.js).

Ảnh gốc goc/mascot-goc.png là ảnh 3D một dáng, có nền. Script này:
  1. Tách nền — dùng mặt nạ goc/mascot-mat-na.png (đã tạo sẵn bằng mô hình BiRefNet-general qua thư viện rembg).
     Thêm --remask để chạy lại mô hình (cần `pip install rembg`; lần đầu tải ~1 GB mô hình).
  2. Khử viền màu nền ở mép (pymatting), sửa alpha ở khe hẹp cạnh vai (mặt nạ ở đó để sót màu nền) và tách ba nét
     lấp lánh cạnh bàn tay thành phần riêng.
     -> png/toshi-goc-tach-nen.png (ảnh cắt nền đúng khổ ảnh gốc)
  3. Chia lớp:
       body   thân (đầu, mũ, khăn, người, tay "thích")
       arm    tay vẫy, vẽ thêm phần ống tay khuất dưới đuôi khăn / nẹp vai, đã gỡ bóng của khăn
       shade  bóng mà đuôi khăn + nẹp vai đổ lên ống tay: lớp nhân màu, dính với thân (tay xoay thì bóng vẫn ở yên)
       occ    miếng che vai: bản sao đuôi khăn + nẹp vai, vẽ đè lên tay
       spark  ba nét lấp lánh (mỗi nét một ô riêng trong ảnh)
     Ghép lại ở tư thế đứng yên phải ra đúng ảnh cắt nền (script tự kiểm tra trên nền sáng và nền tím).
  4. Vẽ miếng dán "mắt nhắm" và "mắt cười" (xoá mắt bằng nội suy màu da + trả lại vân nỉ, kẻ một nét mi cong).
  5. Gói tất cả thành assets/mascot/layers.js (ảnh nhúng dạng data URL để mở scene.html trực tiếp vẫn nạp được vào WebGL).

Mọi toạ độ trong file là điểm ảnh của ĐÚNG ảnh gốc này (1254 x 1254), đo bằng tay. Đổi ảnh gốc thì phải đo lại
(các hằng số viết hoa bên dưới và các mốc trong mascot_rig.js).

Dùng:  python3 tools/build_layers.py            (chạy trong thư mục mascot/src)
Cần:   numpy, pillow, scipy, opencv-python-headless, pymatting
"""
import argparse
import base64
import json
import os

import cv2
import numpy as np
from PIL import Image, ImageDraw
from scipy import ndimage as ndi
from scipy.special import erf

HERE = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))          # mascot/src
ROOT = os.path.dirname(HERE)                                                 # mascot

# ---- tay vẫy
ARM_BOUND = [(793, 548), (838, 556), (985, 375), (1180, 375), (1180, 665), (885, 728), (838, 716), (793, 610)]   # vùng chứa cánh tay
ROOT_ZONE = [(770, 535), (842, 552), (872, 735), (770, 735)]                 # vùng vai: vải tím ở đây là đuôi khăn / nẹp vai, không phải tay
ARM_SEED = (1050, 500)                                                       # một điểm chắc chắn nằm trên bàn tay
EAR_POINTS = [(930, 420), (905, 470)]                                        # hai điểm trên tai nghe: không được lọt vào lớp tay
SHOULDER = (829.0, 574.5)                                                    # mút đuôi khăn: chỗ viền trên của ống tay chui xuống dưới khăn = tâm xoay tay (SHOULDER trong mascot_rig.js)
ARMPIT_X = 845.0                                                             # chỗ viền dưới của ống tay chui xuống dưới nẹp vai
UP_FIT, LOW_FIT = (832, 860), (848, 872)                                     # các cột x sát vai dùng để khớp viền trên / viền dưới của ống tay (đoạn này gần như thẳng)
EXT_REACH = 36                                                               # phần ống tay khuất vẽ thêm ăn sâu vào thân bao nhiêu px (đủ cho tay giơ lên tới ~13°)
SH_SOFT_END = 140.0                                                          # = SH_SOFT[1] trong mascot_rig.js: nhìn từ vai, từ góc này trở đi lớp tay đứng yên với thân
TEX_PATCH = (858, 622, 906, 670)                                             # một mảng ống tay sạch để lấy vân nỉ cho phần vẽ thêm
SHADE_R = 40                                                                 # bề rộng dải bóng mà đuôi khăn / nẹp vai đổ lên ống tay (tách thành lớp riêng); đo: bóng dốc tới ~30 px rồi thoải hẳn
TREND_W = 30                                                                 # đoạn ống tay ngay ngoài dải bóng dùng để ước lượng màu "chưa có bóng"
EDGE_SOFT = 0.62                                                             # độ mềm (sigma, px) của mép ống tay trong ảnh cắt nền
ODD_TOL = 0.11                                                               # điểm sát khăn lệch màu quá mức này so với ống tay thì coi là ám màu khăn
OCC = [(760, 520), (818, 556), (840, 552), (850, 584), (830, 604), (842, 640), (863, 700), (878, 742), (800, 762), (760, 700)]   # miếng che vai
OCC_CUT = [(700, 568), (770, 566), (790, 564.5), (808, 562.2), (820, 558.5), (830, 553), (840, 546), (850, 539), (900, 505)]   # ranh giới vành mũ (trên) / đuôi khăn (dưới): theo nếp gấp rồi đi giữa khe hở
GAP_ROI = (804, 556, 832, 580)                                               # khe hẹp giữa vành mũ, mút đuôi khăn và ống tay: chỗ phải sửa alpha sau khi tách nền
SPARK_ORIGIN = (1002.0, 384.0)                                               # ba nét lấp lánh toả ra từ đầu ngón cái
# ---- mắt
FACE_ANG = np.deg2rad(-8.0)                                                  # mặt hơi nghiêng: trục ngang chếch lên bên phải
EYE_ROI = {'L': (405, 312, 588, 482), 'R': (712, 276, 862, 442)}
FOREHEAD = (560, 250, 700, 330)                                              # mảng da sạch để lấy vân nỉ
LASH_W = {'L': 15.0, 'R': 13.5}                                              # độ dày nét mi
SS = 4


def to_u8(x):
    return (np.clip(x, 0, 1) * 255 + 0.5).astype(np.uint8)


def save_rgba(rgb, alpha, path, crop=None):
    img = Image.fromarray(to_u8(np.dstack([rgb, alpha])), 'RGBA')
    if crop:
        img = img.crop(crop)
    img.save(path)


# ------------------------------------------------------------------ 1. mặt nạ tách nền
def make_mask(src, path):
    from rembg import new_session, remove
    mask = remove(Image.open(src).convert('RGB'), session=new_session('birefnet-general'), only_mask=True, post_process_mask=False)
    mask.save(path)
    print('đã tạo lại mặt nạ', path)


# ------------------------------------------------------------------ 2. ảnh cắt nền
def cutout(src, mask_path):
    """-> (rgb đã khử viền, alpha nhân vật, alpha nét lấp lánh)"""
    from pymatting import estimate_foreground_ml
    rgb = np.asarray(Image.open(src).convert('RGB')).astype(np.float64) / 255
    a = np.asarray(Image.open(mask_path).convert('L')).astype(np.float64) / 255
    # thành phần liên thông: khối lớn nhất = nhân vật, các khối nhỏ tách rời = nét lấp lánh
    lab, n = ndi.label(a > 0.5)
    sizes = ndi.sum(np.ones_like(a), lab, index=np.arange(1, n + 1))
    order = np.argsort(sizes)[::-1]
    main_id = order[0] + 1
    keep = [i + 1 for i in order if sizes[i] > 400]
    # mỗi điểm ảnh thuộc về thành phần gần nó nhất (giữ được viền mềm); bỏ các đốm mờ ở xa
    dist_main = ndi.distance_transform_edt(lab != main_id)
    others = np.isin(lab, [k for k in keep if k != main_id])
    dist_other = ndi.distance_transform_edt(~others) if others.any() else np.full_like(a, 1e9)
    a_clean = np.where(np.minimum(dist_main, dist_other) < 6, a, 0.0)
    a_clean[a_clean < 0.02] = 0
    a_clean[a_clean >= 250 / 255] = 1.0                          # mô hình trả phần ruột ở mức 254/255: đưa về đặc hẳn, không để trong mờ 0,4 %
    is_main = dist_main <= dist_other
    fg = np.clip(estimate_foreground_ml(rgb, a_clean), 0, 1)
    # Trong khe hẹp giữa vành mũ, mút đuôi khăn và ống tay, mô hình cho alpha quá cao ở vài điểm gần như toàn màu nền:
    # đặt lên nền tối sẽ thành đốm sáng. Ở đó tính lại alpha bằng cách tách màu: ảnh gốc = alpha * màu vật + (1 - alpha) * màu nền.
    x0, y0, x1, y1 = GAP_ROI
    pad = 8
    win = (slice(y0 - pad, y1 + pad), slice(x0 - pad, x1 + pad))
    src_w, fg_w, a_w = rgb[win], fg[win], a_clean[win]           # fg_w, a_w là khung nhìn: sửa tại chỗ
    bg = np.median(src_w[a_w < 0.01], axis=0)
    core = (a_w >= 0.98) & (ndi.distance_transform_edt(a_w >= 0.9) >= 2.5)   # điểm của vật nằm hẳn bên trong: màu chắc chắn sạch
    near = ndi.distance_transform_edt(~core, return_distances=False, return_indices=True)
    f_near = fg_w[near[0], near[1]]
    dfb = f_near - bg
    a_mix = np.clip(((src_w - bg) * dfb).sum(-1) / np.maximum((dfb * dfb).sum(-1), 1e-6), 0, 1)
    fix = (a_w > 0.02) & (a_mix < a_w - 0.3)
    fix[:pad], fix[-pad:], fix[:, :pad], fix[:, -pad:] = False, False, False, False
    fg_w[fix], a_w[fix] = f_near[fix], a_mix[fix]
    a_w[a_w < 0.02] = 0
    print(f'  khe hẹp ở vai: sửa alpha của {int(fix.sum())} điểm ám màu nền')
    q = lambda x: to_u8(x).astype(np.float64) / 255              # làm tròn về 8 bit: các bước sau làm việc trên đúng ảnh sẽ lưu ra file
    return q(fg), q(np.where(is_main, a_clean, 0.0)), q(np.where(~is_main, a_clean, 0.0))


# ------------------------------------------------------------------ 3. chia lớp
def poly_mask(shape, pts, blur=0.0):
    h, w = shape
    m = Image.new('L', (w * 4, h * 4), 0)
    ImageDraw.Draw(m).polygon([(x * 4, y * 4) for x, y in pts], fill=255)
    m = np.asarray(m.resize((w, h), Image.LANCZOS)).astype(np.float64) / 255
    if blur > 0:
        m = ndi.gaussian_filter(m, blur)
    return np.clip(m, 0, 1)


def bbox(alpha, pad=8):
    h, w = alpha.shape
    ys, xs = np.nonzero(alpha > 0.004)
    return [max(0, int(xs.min()) - pad), max(0, int(ys.min()) - pad), min(w, int(xs.max()) + 1 + pad), min(h, int(ys.max()) + 1 + pad)]


def split_layers(rgb, a, spark_a, out_dir):
    shape = a.shape
    sat = cv2.cvtColor(to_u8(rgb), cv2.COLOR_RGB2HSV).astype(np.float64)[..., 1] / 255
    # --- tay vẫy: loang từ bàn tay; dừng ở nền trong suốt và ở vải tím trong vùng vai.
    #     Chỉ loang qua điểm ảnh đặc (alpha > 0,5): khe nền giữa tay và tai nghe còn sót alpha rất mờ, không phải cầu nối.
    bound = poly_mask(shape, ARM_BOUND) > 0.5
    root = poly_mask(shape, ROOT_ZONE) > 0.5
    lab, _ = ndi.label((a > 0.5) & bound & ~((sat > 0.42) & root))
    arm = lab == lab[ARM_SEED[1], ARM_SEED[0]]
    arm = ndi.binary_fill_holes(ndi.binary_closing(arm, structure=np.ones((3, 3))) & (a > 0.5) & bound)
    assert not any(arm[y, x] for x, y in EAR_POINTS), 'lớp tay dính sang tai nghe'
    # --- hai đường viền thật của ống tay ở đoạn sát vai (ở đó gần như thẳng): viền trên chui xuống dưới mút đuôi khăn tại SHOULDER,
    #     viền dưới chui xuống dưới nẹp vai tại x = ARMPIT_X. Kéo dài hai đường này thì gặp nhau ở "đỉnh nón" của ống tay.
    def contour(x_range, y_in, y_out):
        """Khớp đường thẳng y = k.x + c vào đường alpha = 0,5 của mép tay (dò từng cột, từ trong tay ra ngoài)."""
        step, pts = (1 if y_out > y_in else -1), []
        for x in range(x_range[0], x_range[1] + 1, 2):
            col = a[:, x]
            for y in range(y_in, y_out, step):
                if col[y] >= 0.5 > col[y + step]:
                    pts.append((x, y + step * (col[y] - 0.5) / (col[y] - col[y + step])))
                    break
        pts = np.array(pts)
        k, c = np.polyfit(pts[:, 0], pts[:, 1], 1)
        assert np.abs(pts[:, 1] - (k * pts[:, 0] + c)).max() < 0.6, 'mép ống tay sát vai không còn thẳng: đo lại UP_FIT / LOW_FIT'
        return k, c
    ku, cu = contour(UP_FIT, 610, 500)                            # viền trên
    kl, cl = contour(LOW_FIT, 660, 730)                           # viền dưới
    top = np.array([SHOULDER[0], ku * SHOULDER[0] + cu])
    assert abs(top[1] - SHOULDER[1]) < 0.75, f'SHOULDER phải nằm trên viền trên của ống tay (y = {top[1]:.2f})'
    low = lambda x: np.array([x, kl * x + cl])
    apex = np.array([(cl - cu) / (ku - kl), ku * (cl - cu) / (ku - kl) + cu])
    yy, xx = np.mgrid[0:shape[0], 0:shape[1]]
    # mút đuôi khăn và mép nẹp vai có vài điểm ảnh nhạt màu bị loang nhầm vào tay (nằm ngoài hai đường viền): trả lại cho thân
    arm &= ~((xx <= SHOULDER[0] + 4) & (yy < ku * xx + cu - 0.75)) & ~((xx <= ARMPIT_X + 4) & (yy > kl * xx + cl + 0.75))

    body = (a > 0.5) & ~arm
    d_body = ndi.distance_transform_edt(~body)                    # khoảng cách tới điểm thân gần nhất
    d_arm = ndi.distance_transform_edt(~arm)
    # mép mềm (alpha <= 0,5) của đường bao thuộc về phần nào gần nó hơn: tay hay thân
    arm_soft = (a <= 0.5) & (a > 0.02) & (d_arm <= 4) & (d_arm < d_body)
    arm_all = arm | arm_soft
    # --- hai điểm ảnh của tay nằm sát đuôi khăn / nẹp vai là chỗ màu tím và màu tay hoà vào nhau lúc dựng ảnh gốc ("seam"):
    #     lớp tay vẽ lại chúng bằng màu ống tay, còn phần "tím" của chúng giao cho lớp thân (tính ở cuối, khi đã có màu ống tay)
    occ_m = poly_mask(shape, OCC, blur=4.0)                       # vùng vai (miếng che vai)
    # miếng che chỉ gồm đuôi khăn + nẹp vai. Vành mũ nằm ngay phía trên (cách đuôi khăn một nếp gấp rồi một khe hở) phải bị loại ra,
    # nếu không lúc nghiêng đầu vành mũ sà xuống sẽ bị vẽ đè lên mép trên của ống tay
    cut_x, cut_y = zip(*OCC_CUT)
    occ_m = np.where(yy < np.interp(xx, cut_x, cut_y), 0.0, occ_m)
    seam = arm & (occ_m > 0.5) & (d_body <= 2.0)                  # hai điểm ảnh của tay nằm sát đuôi khăn / nẹp vai

    # --- phần ống tay khuất dưới đuôi khăn và nẹp vai (vẽ thêm). Tay xoay quanh SHOULDER nên phần này lộ ra khi tay giơ lên
    #     hoặc khi đầu nghiêng kéo đuôi khăn lệch đi. Hình dạng: kéo dài ĐÚNG hai đường viền thật của ống tay vào trong thân.
    #     Mép trên của phần khuất (viền trên kéo dài) KHÔNG xoay theo tay: mascot_rig.js giữ nó đứng yên với thân ("khớp vai mềm",
    #     xem shoulderWeight), nếu không tay giơ quá ~7° là mép này tuột khỏi mép dưới của đuôi khăn và hở nền.
    hide_ang = 180.0 - np.degrees(np.arctan(-ku))                 # góc của mép khuất nhìn từ vai (độ, thuận kim đồng hồ từ hướng +x)
    assert hide_ang - SH_SOFT_END > 2.0, f'mép khuất của ống tay ở {hide_ang:.1f}°: SH_SOFT trong mascot_rig.js phải kết thúc trước góc này ít nhất 2°'
    u_in = np.array([-1.0, -ku]) / np.hypot(1.0, ku)              # dọc viền trên, đi vào trong thân
    cb, sb = np.cos(np.deg2rad(13.0)), np.sin(np.deg2rad(13.0))
    p1 = top + 24 * u_in                                          # 24 px đầu bám đúng viền thật (đuôi khăn ở đó mỏng, lệch là ló ra ngoài) ...
    p2 = p1 + 34 * np.array([u_in[0] * cb - u_in[1] * sb, u_in[0] * sb + u_in[1] * cb])   # ... vào sâu hơn thì chếch lên 13° để tay giơ cao không hở khe
    ext_poly = [low(ARMPIT_X + 12) + (0, -14), top + (16, 13), (top[0] + 12, ku * (top[0] + 12) + cu),   # ba điểm đầu nằm trong / trên mép tay thật
                p1, p2, low(ARMPIT_X - EXT_REACH), low(ARMPIT_X + 12)]
    # (poly_mask tính theo góc điểm ảnh, hai đường viền thì đo theo tâm điểm ảnh: lệch nhau nửa điểm ảnh nên cộng 0,5)
    ext_a = np.clip(ndi.gaussian_filter(poly_mask(shape, [(p[0] + 0.5, p[1] + 0.5) for p in ext_poly]), 0.55), 0, 1)   # mép mềm ~2,4 px như mép tay thật
    ext_a = np.where(body & (a >= 0.98), ext_a, 0.0)              # chỉ nằm dưới chỗ thân đặc hẳn: đứng yên thì không ló ra
    ext_a[ext_a < 0.004] = 0
    ext = ext_a > 0
    synth = ext | seam                                            # những điểm của lớp tay phải vẽ màu mới hoàn toàn
    assert occ_m[ext].min() > 0.995, 'miếng che vai (OCC) chưa phủ hết phần ống tay vẽ thêm'

    # --- bóng tiếp xúc. Đuôi khăn và nẹp vai đổ bóng lên ống tay trong khoảng SHADE_R px. Bóng phải ở yên với khăn / nẹp chứ không
    #     xoay theo tay, nên tách riêng: lớp tay chứa ống tay "chưa có bóng", lớp bóng (nhân màu) dính với thân vẽ đè lên.
    #     Màu "chưa có bóng" của một điểm = màu ống tay ở ngoài dải bóng, chiếu dọc theo ống tay (theo tia đi ra từ đỉnh nón).
    def blur_in(img, mask, sigma):                                # làm mờ chỉ dùng các điểm trong mask
        m = mask.astype(np.float64)
        den = np.maximum(ndi.gaussian_filter(m, sigma), 1e-6)
        return np.dstack([ndi.gaussian_filter(img[..., c] * m, sigma) for c in range(3)]) / den[..., None]

    def fit_in(img, mask, sigma, box):
        """Như blur_in nhưng khớp mặt phẳng cục bộ (hồi quy tuyến tính, trọng số Gauss) thay vì lấy trung bình:
        sát mép mask, nơi màu đang đổi dốc, trung bình bị kéo lệch về phía trong còn mặt phẳng thì không. Chỉ tính trong hộp box."""
        x0, y0, x1, y1 = box
        m = mask[y0:y1, x0:x1].astype(np.float64)
        gy, gx = np.mgrid[0:y1 - y0, 0:x1 - x0].astype(np.float64)
        g = lambda z: ndi.gaussian_filter(z, sigma)
        s0, sx, sy = g(m), g(m * gx), g(m * gy)
        mx, my = sx - gx * s0, sy - gy * s0                       # mô-men quanh từng điểm
        mxx = g(m * gx * gx) - 2 * gx * sx + gx * gx * s0
        mxy = g(m * gx * gy) - gx * sy - gy * sx + gx * gy * s0
        myy = g(m * gy * gy) - 2 * gy * sy + gy * gy * s0
        det = s0 * (mxx * myy - mxy * mxy) - mx * (mx * myy - mxy * my) + my * (mx * mxy - mxx * my)
        ok = det > 1e-3 * s0 ** 3 * sigma ** 4                    # đủ điểm, không thẳng hàng
        out = np.zeros(m.shape + (3,))
        for c in range(3):
            f = img[y0:y1, x0:x1, c] * m
            f0, fx, fy = g(f), g(f * gx), g(f * gy)
            fx, fy = fx - gx * f0, fy - gy * f0
            plane = (f0 * (mxx * myy - mxy * mxy) - mx * (fx * myy - mxy * fy) + my * (fx * mxy - mxx * fy)) / np.where(ok, det, 1.0)
            out[..., c] = np.where(ok, plane, f0 / np.maximum(s0, 1e-6))
        full = np.zeros_like(img)
        full[y0:y1, x0:x1] = out
        return full

    d_root = ndi.distance_transform_edt(~(body & (occ_m > 0.5)))
    zone = (arm_all & (d_root < SHADE_R)) | synth
    # Màu "chưa có bóng" theo toạ độ nón (góc quanh đỉnh nón, khoảng cách tới khăn / nẹp): với từng góc, khớp một đường thẳng
    # màu ~ khoảng cách trên đoạn ống tay ngay NGOÀI dải bóng rồi kéo dài vào trong. Nhờ vậy những gì chạy dọc ống tay
    # (viền sáng, dải sẫm sát mép trên, độ sáng tăng dần về phía khuỷu) ở lại lớp tay; lớp bóng chỉ còn phần tối đi ở sát khăn / nẹp.
    theta = np.arctan2(yy - apex[1], xx - apex[0])
    th0, th1 = np.arctan(ku), np.arctan(kl)                       # viền trên, viền dưới
    nb = 240
    tb = np.clip((theta - th0) / (th1 - th0) * nb, 0, nb - 1e-6)  # số thứ tự góc (thực); ngoài hình nón thì lấy theo mép gần nhất
    trend = arm & (a >= 0.98) & (d_root >= SHADE_R) & (d_root < SHADE_R + TREND_W) & (theta > th0) & (theta < th1)
    ti, td = tb[trend].astype(int), d_root[trend] - SHADE_R
    kern = lambda v: ndi.gaussian_filter1d(v, 6.0, mode='nearest')   # gộp các góc lân cận (~0,6°) cho đỡ nhiễu
    n = kern(np.bincount(ti, minlength=nb).astype(np.float64))
    sd, sdd = kern(np.bincount(ti, td, nb)), kern(np.bincount(ti, td * td, nb))
    good = n > 12                                                 # sát viền dưới ống tay cong lên nên vài góc cuối không có điểm nào: lấy theo góc gần nhất
    assert good.sum() > 0.9 * nb, 'quá nhiều góc không đủ điểm ống tay sạch để ước lượng màu'
    c0, c1 = np.zeros((nb, 3)), np.zeros((nb, 3))
    for c in range(3):
        sc, sdc = kern(np.bincount(ti, rgb[trend][:, c], nb)), kern(np.bincount(ti, td * rgb[trend][:, c], nb))
        with np.errstate(divide='ignore', invalid='ignore'):
            k1 = np.clip((n * sdc - sd * sc) / (n * sdd - sd * sd), 0.0, 1.6 / 255)   # chỉ nhận "càng xa thân càng sáng", và không quá dốc
            k0 = (sc - k1 * sd) / n
        gi = np.flatnonzero(good)
        c1[:, c], c0[:, c] = np.interp(np.arange(nb), gi, k1[gi]), np.interp(np.arange(nb), gi, k0[gi])
    ys, xs = np.nonzero(zone)
    f = tb[ys, xs]
    i0 = np.minimum(f.astype(int), nb - 2)
    w = (f - i0)[:, None]
    dz = (d_root[ys, xs] - SHADE_R)[:, None]                      # trong thân (phần vẽ thêm) d_root = 0: màu giữ nguyên như ở sát mép khăn
    base = np.zeros_like(rgb)
    base[ys, xs] = (c0[i0] + c1[i0] * dz) * (1 - w) + (c0[i0 + 1] + c1[i0 + 1] * dz) * w
    solid = arm & ~seam & (a >= 0.98)                             # nơi đo được bóng
    measured = solid & (d_root < SHADE_R)
    fade = np.clip((d_root - (SHADE_R - 6)) / 6.0, 0, 1)
    fade = fade * fade * (3 - 2 * fade)                           # bóng tan dần về 0 ở rìa ngoài của dải
    # độ sáng "có bóng": sát mép khăn bóng đổi rất dốc nên lọc hẹp (1,5 px); ra xa bóng thoai thoải thì lọc rộng (4 px)
    # để các nếp, vệt cỡ vừa của vải ở lại lớp tay chứ không bị tính nhầm thành bóng
    zy, zx = np.nonzero(measured)
    zbox = (max(zx.min() - 24, 0), max(zy.min() - 24, 0), min(zx.max() + 25, shape[1]), min(zy.max() + 25, shape[0]))
    far = np.clip((d_root - 4.0) / 10.0, 0, 1)
    far = (far * far * (3 - 2 * far))[..., None]
    shaded = fit_in(rgb, solid, 1.5, zbox) * (1 - far) + fit_in(rgb, solid, 4.0, zbox) * far
    shade = np.ones_like(rgb)
    ratio = np.clip(shaded[measured] / np.maximum(base[measured], 1e-3), 0.3, 1.0)
    shade[measured] = 1 - (1 - ratio) * (1 - fade[measured])[:, None]
    # kéo bóng ra 8 px quanh phần đo được: phủ hai điểm ảnh sát thân, mép mềm, và chỗ tay sẽ lấn sang khi xoay
    dist_s, near_s = ndi.distance_transform_edt(~solid, return_indices=True)
    grow = ~solid & (dist_s <= 8)
    shade[grow] = shade[near_s[0][grow], near_s[1][grow]]
    dark = shade.min(axis=2) < 0.998
    assert occ_m[dark & body].min() > 0.99, 'lớp bóng lấn sang phần thân không được miếng che vai vẽ lại'

    # --- màu lớp tay: tay thật trong dải bóng thì gỡ bóng (chia cho hệ số bóng); phần vẽ mới = màu "chưa có bóng" + vân nỉ
    #     (vân nỉ: phần tần số cao của một mảng ống tay sạch, lát gương)
    arm_rgb = rgb.copy()
    lift = arm_all & (d_root < SHADE_R) & ~synth
    arm_rgb[lift] = np.clip(rgb[lift] / shade[lift], 0, 1)
    # vài điểm sát khăn còn ám tím (màu khăn loang sang lúc dựng ảnh gốc): gỡ bóng xong chúng thành đốm hồng, nên vẽ lại luôn
    odd = lift & (d_root < 10) & (np.abs(arm_rgb - base).max(axis=2) > ODD_TOL)
    print(f'  gốc tay: {int(seam.sum())} điểm sát mép + {int(ext.sum())} điểm khuất vẽ mới, {int(odd.sum())} điểm ám màu vẽ lại, bóng đậm nhất x{shade[measured].min():.2f}')
    synth = synth | odd
    tx0, ty0, tx1, ty1 = TEX_PATCH
    patch = rgb[ty0:ty1, tx0:tx1]
    assert (arm & (a >= 0.98) & (d_root >= 12))[ty0:ty1, tx0:tx1].all(), 'TEX_PATCH phải nằm gọn trong ống tay, cách khăn / nẹp vai ít nhất 12 px'
    hp = patch - np.dstack([ndi.gaussian_filter(patch[..., c], 2.5) for c in range(3)])
    hp = np.concatenate([np.concatenate([hp, hp[:, ::-1]], 1), np.concatenate([hp[::-1], hp[::-1, ::-1]], 1)], 0)
    ys, xs = np.nonzero(synth)
    lum = lambda c: c @ np.array([0.299, 0.587, 0.114])
    gain = lum(base[ys, xs]) / lum(patch.reshape(-1, 3)).mean()   # chỗ tối thì vân cũng nhạt theo
    arm_rgb[ys, xs] = np.clip(base[ys, xs] + hp[(ys - ys.min()) % hp.shape[0], (xs - xs.min()) % hp.shape[1]] * gain[:, None], 0, 1)
    arm_a = np.where(arm_all, a, ext_a)
    # ngay tại chỗ nối ở nách, alpha của ảnh gốc còn gồm cả phần của nẹp vai (điểm ảnh phủ kín vì có nẹp chứ không phải vì có tay):
    # ở đó mép lớp tay lấy theo đường viền dưới, cùng độ mềm, để viền tay chạy thẳng một mạch từ phần thật sang phần vẽ thêm
    d_low = ((kl * xx + cl) - yy) / np.hypot(1, kl)               # khoảng cách tới viền dưới (dương = phía trong ống tay)
    joint_low = arm_all & (xx <= ARMPIT_X + 4) & (d_low < 3)
    arm_a = np.where(joint_low, np.minimum(arm_a, 0.5 * (1 + erf(d_low / (EDGE_SOFT * np.sqrt(2))))), arm_a)
    # --- lớp thân ở các điểm "seam": tách màu gốc = c * tím của khăn + (1 - c) * màu ống tay (có bóng) -> lớp thân nhận màu tím với alpha c.
    #     Đứng yên thì ghép lại ra đúng ảnh gốc; tay xoay đi thì mép khăn vẫn là một đường tím khử răng cưa sạch, không kéo theo màu tay.
    core_body = body & (a >= 0.98) & (ndi.distance_transform_edt(body) >= 2.5)
    near_b = ndi.distance_transform_edt(~core_body, return_distances=False, return_indices=True)
    f_p = blur_in(rgb, core_body, 1.0)[near_b[0][seam], near_b[1][seam]]
    f_s = (base * shade)[seam]
    dps = f_p - f_s
    cover = np.clip(((rgb[seam] - f_s) * dps).sum(1) / np.maximum((dps * dps).sum(1), 1e-6), 0, 1)
    body_rgb = rgb.copy()
    body_rgb[seam] = f_p
    body_a = np.where(arm_all, 0.0, a)
    body_a[seam] = a[seam] * cover
    # --- miếng che vai: bản sao đuôi khăn + nẹp vai của lớp thân, vẽ đè lên tay và lớp bóng.
    #     Phần ruột (đặc hẳn) có ở cả hai lớp nên không bao giờ hở. Còn mép mềm (alpha < 1) mà nằm ở cả hai lớp thì bị phủ hai lần,
    #     mép sẽ đậm và dày hơn ảnh gốc: vì vậy ở mép mềm lớp thân chỉ giữ phần mà miếng che chưa phủ (che đè lên thân = đúng alpha gốc).
    occ_a = body_a * occ_m
    body_a = np.where(body_a >= 1 - 1e-6, body_a, body_a * (1 - occ_m) / np.maximum(1 - occ_a, 1e-6))

    boxes = {'body': bbox(body_a), 'arm': bbox(arm_a), 'occ': bbox(occ_a), 'shade': bbox(1 - shade.min(axis=2)), 'spark': bbox(spark_a)}
    save_rgba(body_rgb, body_a, os.path.join(out_dir, 'L_body.png'), boxes['body'])
    save_rgba(arm_rgb, arm_a, os.path.join(out_dir, 'L_arm.png'), boxes['arm'])
    save_rgba(body_rgb, occ_a, os.path.join(out_dir, 'L_occ.png'), boxes['occ'])
    save_rgba(shade, np.ones_like(a), os.path.join(out_dir, 'L_shade.png'), boxes['shade'])   # ảnh đặc; màu = hệ số nhân (trắng = không bóng)
    # --- ba nét lấp lánh: trục, gốc, ngọn của từng nét. Mỗi nét được cắt riêng (chỉ gồm điểm ảnh của chính nó) rồi xếp cạnh nhau
    #     thành một ảnh: hộp bao của các nét chồng lên nhau, nếu cắt cả ba từ một ảnh chung thì mép của nét bên cạnh bị vẽ hai lần.
    slab, sn = ndi.label(spark_a > 0.3)
    owner = slab[tuple(ndi.distance_transform_edt(slab == 0, return_distances=False, return_indices=True))]   # mép mềm thuộc về nét gần nhất
    origin = np.array(SPARK_ORIGIN)
    strokes = []
    for i in range(1, sn + 1):
        ys, xs = np.nonzero(slab == i)
        if len(xs) < 300:
            continue
        pts = np.stack([xs, ys], 1).astype(np.float64)
        c = pts.mean(0)
        ax = np.linalg.svd(pts - c, full_matrices=False)[2][0]
        if np.dot(ax, c - origin) < 0:
            ax = -ax
        t = (pts - c) @ ax
        strokes.append({'c': c.round(1).tolist(), 'axis': ax.round(4).tolist(), 'base': (c + ax * t.min()).round(1).tolist(), 'tip': (c + ax * t.max()).round(1).tolist(),
                        'box': [int(xs.min()) - 6, int(ys.min()) - 6, int(xs.max()) + 7, int(ys.max()) + 7], 'label': i})
    strokes.sort(key=lambda s: s['c'][1])
    gap = 4                                                       # khoảng trống giữa các ô để lọc ảnh không lem sang ô bên cạnh
    aw = sum(s['box'][2] - s['box'][0] for s in strokes) + gap * (len(strokes) + 1)
    ah = max(s['box'][3] - s['box'][1] for s in strokes) + 2 * gap
    tile_rgb, tile_a, back, x = np.zeros((ah, aw, 3)), np.zeros((ah, aw)), np.zeros_like(spark_a), gap
    for s in strokes:
        x0, y0, x1, y1 = s['box']
        w, h = x1 - x0, y1 - y0
        own = np.where(owner[y0:y1, x0:x1] == s.pop('label'), spark_a[y0:y1, x0:x1], 0.0)
        tile_rgb[gap:gap + h, x:x + w] = rgb[y0:y1, x0:x1]
        tile_a[gap:gap + h, x:x + w] = own
        back[y0:y1, x0:x1] += own
        s['uv'] = [round(x / aw, 6), round(gap / ah, 6), round((x + w) / aw, 6), round((gap + h) / ah, 6)]   # ô của nét trong ảnh spark
        x += w + gap
    assert np.abs(back - spark_a).max() < 0.02, 'các ô nét lấp lánh ghép lại không ra đúng ảnh gốc'
    save_rgba(tile_rgb, tile_a, os.path.join(out_dir, 'L_spark.png'))

    # --- kiểm tra: ghép thân + tay + bóng + miếng che (tư thế đứng yên) phải ra đúng ảnh cắt nền, trên nền sáng lẫn nền tối
    def over(top_rgb, top_a, bot_rgb, bot_a):
        oa = top_a + bot_a * (1 - top_a)
        return (top_rgb * top_a[..., None] + bot_rgb * (bot_a * (1 - top_a))[..., None]) / np.maximum(oa, 1e-6)[..., None], oa
    c_rgb, c_a = over(arm_rgb, arm_a, body_rgb, body_a)
    c_rgb, c_a = over(body_rgb, occ_a, c_rgb * shade, c_a)
    worst = 0
    for name, bgc in (('nền sáng', (0.95, 0.92, 0.95)), ('nền tím', (0.357, 0.161, 0.510))):
        bgc = np.array(bgc)
        diff = np.abs((c_rgb * c_a[..., None] + bgc * (1 - c_a)[..., None]) - (rgb * a[..., None] + bgc * (1 - a)[..., None])).max(axis=2)
        print(f'  ghép lại so với ảnh cắt nền, {name}: lệch lớn nhất {diff.max():.3f}, số điểm lệch > 0,1: {int((diff > 0.1).sum())}')
        worst = max(worst, int((diff > 0.1).sum()))
    assert worst < 120, 'các lớp ghép lại không khớp ảnh cắt nền'
    return {'boxes': boxes, 'strokes': strokes, 'sparkOrigin': list(SPARK_ORIGIN)}


# ------------------------------------------------------------------ 4. miếng dán mắt
def eye_patches(rgb, a, out_dir):
    h, w = a.shape
    u8 = to_u8(rgb)
    hsv = cv2.cvtColor(u8, cv2.COLOR_RGB2HSV).astype(np.float64)
    hue, sat, val = hsv[..., 0] * 2, hsv[..., 1] / 255, hsv[..., 2] / 255
    cf, sf = np.cos(FACE_ANG), np.sin(FACE_ANG)
    blush_all = (sat > 0.13) & (val > 0.80) & ((hue < 20) | (hue > 320))
    skin_all = (val > 0.80) & (sat < 0.17)
    # vân nỉ: phần tần số cao của một mảng da sạch ở trán, lát gương cho đủ rộng
    fx0, fy0, fx1, fy1 = FOREHEAD
    fore = rgb[fy0:fy1, fx0:fx1]
    hp = fore - np.dstack([ndi.gaussian_filter(fore[..., c], 3) for c in range(3)])
    tile = np.tile(np.concatenate([np.concatenate([hp, hp[:, ::-1]], 1), np.concatenate([hp[::-1], hp[::-1, ::-1]], 1)], 0), (3, 2, 1))

    def stroke_mask(c, pts_local, width_fn, box):
        """Nét cong có độ dày thay đổi, vẽ ở độ phân giải gấp SS rồi thu lại. pts_local: [(s, t, u)], u trong [-1, 1]."""
        x0, y0, x1, y1 = box
        img = Image.new('L', ((x1 - x0) * SS, (y1 - y0) * SS), 0)
        d = ImageDraw.Draw(img)
        for s, t, u in pts_local:
            x, y = c[0] + s * cf - t * sf, c[1] + s * sf + t * cf
            r = width_fn(u) / 2 * SS
            d.ellipse([(x - x0) * SS - r, (y - y0) * SS - r, (x - x0) * SS + r, (y - y0) * SS + r], fill=255)
        m = np.asarray(img.resize((x1 - x0, y1 - y0), Image.LANCZOS)).astype(np.float64) / 255
        return np.clip(ndi.gaussian_filter(m, 0.55), 0, 1)

    meta = {}
    for name, (x0, y0, x1, y1) in EYE_ROI.items():
        # vùng mắt = các mảng tối lớn trong khung, lấy bao lồi
        box = np.zeros_like(a, dtype=bool)
        box[y0:y1, x0:x1] = True
        dark = box & ~skin_all & ~blush_all
        lab, n = ndi.label(dark)
        sizes = ndi.sum(dark, lab, index=np.arange(1, n + 1))
        core = np.zeros_like(dark)
        for i in np.argsort(sizes)[::-1][:3]:
            if sizes[i] > 300:
                core |= lab == i + 1
        hull = np.zeros((h, w), np.uint8)
        cv2.fillConvexPoly(hull, cv2.convexHull(np.stack(np.nonzero(core)[::-1], 1).astype(np.int32)), 255)
        hull = hull > 0
        ys, xs = np.nonzero(hull)
        c = (xs.mean(), ys.mean())
        s_all = (xs - c[0]) * cf + (ys - c[1]) * sf
        t_all = -(xs - c[0]) * sf + (ys - c[1]) * cf
        s0, s1, t0, t1 = s_all.min(), s_all.max(), t_all.min(), t_all.max()
        hgt = t1 - t0
        lash_rgb = np.median(rgb[core & (val < 0.42) & (sat < 0.55)], axis=0)
        # --- xoá mắt. Má hồng nằm sát mép dưới của mắt: nội suy da từ vùng KHÔNG có má hồng (kẻo màu hồng loang lên),
        #     rồi dựng lại phần má hồng bị mắt che bằng cách lấy đối xứng qua tâm má.
        hole = ndi.binary_dilation(hull, iterations=6)
        pad = 26
        bx0, by0, bx1, by1 = xs.min() - pad, ys.min() - pad, xs.max() + pad + 1, ys.max() + pad + 1
        bl_lab, bl_n = ndi.label(blush_all & (a > 0.9))
        near = ndi.binary_dilation(hole, iterations=14)
        bl = np.isin(bl_lab, [i for i in range(1, bl_n + 1) if (bl_lab == i).sum() > 800 and ((bl_lab == i) & near).any()])
        if bl.any():
            by1 = max(by1, np.nonzero(bl)[0].max() + 14)
            bx0 = min(bx0, np.nonzero(bl)[1].min() - 14)
            bx1 = max(bx1, np.nonzero(bl)[1].max() + 14)
        zone = ndi.binary_dilation(bl, iterations=10)                    # má hồng + mép mờ của nó
        sub = u8[by0:by1, bx0:bx1].copy()
        hm, zm = hole[by0:by1, bx0:bx1], zone[by0:by1, bx0:bx1]
        m1 = hm | zm
        filled = cv2.inpaint(sub, m1.astype(np.uint8) * 255, 7, cv2.INPAINT_TELEA).astype(np.float64) / 255
        filled = np.dstack([ndi.gaussian_filter(filled[..., k], 2.5) for k in range(3)]) * m1[..., None] + filled * (~m1[..., None])
        orig = rgb[by0:by1, bx0:bx1]
        tint = np.zeros_like(filled)
        if bl.any():
            rows = np.nonzero(bl.any(axis=1))[0]
            widths = np.array([bl[r].sum() for r in rows])
            yc = float(rows[widths >= widths.max() * 0.97].mean())
            xr = np.nonzero(bl[int(round(yc))])[0]
            xc = float((xr.min() + xr.max()) / 2)
            delta = (orig - filled) * (zm & ~hm)[..., None]              # sắc hồng đo được ở phần má không bị che
            delta = np.dstack([ndi.gaussian_filter(delta[..., k], 1.0) for k in range(3)])
            hy, hx = np.nonzero(hm & zm)
            qy, qx = np.round(2 * (yc - by0) - hy).astype(int), np.round(2 * (xc - bx0) - hx).astype(int)
            ok = (qy >= 0) & (qy < hm.shape[0]) & (qx >= 0) & (qx < hm.shape[1])
            ok[ok] &= (zm & ~hm)[qy[ok], qx[ok]]
            tint[hy[ok], hx[ok]] = delta[qy[ok], qx[ok]]
            tint = np.minimum(np.dstack([ndi.gaussian_filter(tint[..., k], 1.2) for k in range(3)]), 0.0)   # má hồng chỉ làm đậm thêm, không làm sáng
        soft_h = np.clip(ndi.gaussian_filter(hm.astype(np.float64), 1.5), 0, 1)[..., None]
        skin = np.clip(filled + tint + tile[:by1 - by0, :bx1 - bx0], 0, 1)
        skin = orig * (1 - soft_h) + skin * soft_h
        pbox = (int(bx0), int(by0), int(bx1), int(by1))
        # --- nét mi: "closed" võng xuống (chớp mắt), "happy" vồng lên (mắt cười)
        us = np.linspace(-1, 1, 400)
        half_w, sc, thick = (s1 - s0) / 2 - 9, (s0 + s1) / 2, LASH_W[name]
        wfn = lambda u: thick * (0.42 + 0.58 * (1 - abs(u) ** 2.2))
        shapes = {
            'closed': [(sc + half_w * u, t0 + hgt * 0.60 + hgt * 0.15 * (1 - u * u), u) for u in us],
            'happy': [(sc + half_w * 0.94 * u, t0 + hgt * 0.66 - hgt * 0.25 * (1 - u * u), u) for u in us],
        }
        feather = np.clip(ndi.gaussian_filter(ndi.binary_dilation(hm, iterations=4).astype(np.float64), 3.0) * 1.25 - 0.12, 0, 1)
        for st, pts in shapes.items():
            m = stroke_mask(c, pts, wfn, pbox)
            ao = np.clip(ndi.gaussian_filter(m, 3.2) * 0.9, 0, 1)[..., None]                      # bóng mờ quanh nét (chất nỉ nổi)
            out = skin * (1 - 0.16 * ao) + np.array([0.60, 0.48, 0.62]) * 0.16 * ao
            shade = lash_rgb * (1.0 + 0.10 * (ndi.gaussian_filter(m, 2.0) - m))[..., None]       # mép nét hơi sáng hơn lõi
            out = out * (1 - m[..., None]) + np.clip(shade, 0, 1) * m[..., None]
            save_rgba(out, feather * a[by0:by1, bx0:bx1], os.path.join(out_dir, f'L_eye{name}_{st}.png'))
        meta[name] = {'c': [round(float(c[0]), 1), round(float(c[1]), 1)], 'box': list(pbox)}
    return meta


# ------------------------------------------------------------------ 5. gói thành layers.js
def pack(work, meta, out):
    files = {'body': 'L_body.png', 'arm': 'L_arm.png', 'occ': 'L_occ.png', 'shade': 'L_shade.png', 'spark': 'L_spark.png',
             'eyeL_closed': 'L_eyeL_closed.png', 'eyeL_happy': 'L_eyeL_happy.png', 'eyeR_closed': 'L_eyeR_closed.png', 'eyeR_happy': 'L_eyeR_happy.png'}
    meta = dict(meta)
    meta['images'] = {k: 'data:image/png;base64,' + base64.b64encode(open(os.path.join(work, f), 'rb').read()).decode('ascii') for k, f in files.items()}
    with open(out, 'w') as fh:
        fh.write('// Tạo tự động bởi tools/build_layers.py từ goc/mascot-goc.png — không sửa tay.\n')
        fh.write('window.MASCOT_LAYERS = ' + json.dumps(meta, separators=(',', ':')) + ';\n')
    print(f'ghi {out}  ({os.path.getsize(out) / 1e6:.2f} MB)')


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--src', default=os.path.join(ROOT, 'goc', 'mascot-goc.png'))
    ap.add_argument('--mask', default=os.path.join(ROOT, 'goc', 'mascot-mat-na.png'))
    ap.add_argument('--remask', action='store_true', help='chạy lại mô hình tách nền (rembg, BiRefNet-general)')
    ap.add_argument('--work', default=os.path.join(HERE, 'build', 'layers'), help='thư mục chứa các lớp PNG trung gian')
    ap.add_argument('--out', default=os.path.join(HERE, 'assets', 'mascot', 'layers.js'))
    ap.add_argument('--cutout', default=os.path.join(ROOT, 'png', 'toshi-goc-tach-nen.png'), help='nơi lưu ảnh cắt nền')
    a = ap.parse_args()
    os.makedirs(a.work, exist_ok=True)
    os.makedirs(os.path.dirname(a.out), exist_ok=True)
    if a.remask or not os.path.exists(a.mask):
        make_mask(a.src, a.mask)
    print('1-2. tách nền, khử viền màu')
    rgb, alpha, spark = cutout(a.src, a.mask)
    save_rgba(rgb, alpha + spark, a.cutout)
    ys, xs = np.nonzero(alpha > 0.02)
    print(f'  nhân vật: x {xs.min()}..{xs.max()}, y {ys.min()}..{ys.max()}  ->  {a.cutout}')
    print('3. chia lớp')
    meta = split_layers(rgb, alpha, spark, a.work)
    print('4. miếng dán mắt')
    meta['eyes'] = eye_patches(rgb, alpha, a.work)
    meta = {'size': [alpha.shape[1], alpha.shape[0]], 'boxes': meta['boxes'], 'strokes': meta['strokes'], 'sparkOrigin': meta['sparkOrigin'], 'eyes': meta['eyes']}
    print('5. gói')
    pack(a.work, meta, a.out)


if __name__ == '__main__':
    main()
