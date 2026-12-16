"""Chuẩn bị ảnh nền cho cảnh "Toshi đồng hành" (scene_thuyen.html): tách ảnh thành hai lớp
  - con thuyền (boong, lan can, mép thuyền) và nhân vật: đứng yên;
  - cảnh phía sau (trời, núi, mặt nước): nước gợn, mây trôi, cả lớp đung đưa rất nhẹ theo nhịp thuyền.

    python3 tools/prep_canh.py <ảnh gốc> <mặt nạ người> <thư mục ra> [--xem <thư mục ảnh soi>]

<mặt nạ người> là ảnh xám do tools/tach_nguoi.py tạo ra (trắng = người).

Ra (trong <thư mục ra>, thường là assets/thuyen/):
     nen.png     cảnh phía sau: ảnh gốc đã xoá thuyền và người. Sau lưng người là màu nền do phép tách mép mềm
                 (matting) ước lượng; chỗ thân thuyền lấy màu của điểm cảnh gần nhất.
     mat-na.png  R = chỗ cảnh phía sau lộ ra, G = trời, B = người (0..255, mép mềm)
     nguoi.png   nhân vật cắt khỏi ảnh (RGBA); ở mép tóc, mép áo đã gỡ màu nền lẫn vào (để cảnh phía sau xê dịch
                 mà không kéo theo viền màu cũ)
     canh.js     ảnh gốc và ba ảnh trên ở dạng data URL (window.CANH) để trang mở thẳng từ ổ đĩa vẫn nạp được vào WebGL

Các số đo dưới đây (đường bờ, mép boong, vùng nước nhạt) là của riêng tấm ảnh 1086 x 1448 này;
đổi ảnh thì phải đo lại. Mọi toạ độ là điểm ảnh của ảnh gốc.
"""
import argparse, base64, io, json, os
import cv2
import numpy as np
from PIL import Image, ImageDraw
from scipy import ndimage as ndi
from pymatting import estimate_foreground_ml

ap = argparse.ArgumentParser()
ap.add_argument('photo'); ap.add_argument('person'); ap.add_argument('out'); ap.add_argument('--xem')
a = ap.parse_args()
os.makedirs(a.out, exist_ok=True)

rgb = np.asarray(Image.open(a.photo).convert('RGB'))
H, W = rgb.shape[:2]
assert (W, H) == (1086, 1448), (W, H)
person = np.asarray(Image.open(a.person).convert('L')).astype(np.float32) / 255
assert person.shape == (H, W), person.shape
hsv = cv2.cvtColor(rgb, cv2.COLOR_RGB2HSV_FULL).astype(np.float32)        # H, S, V đều 0..255
hue, sat, val = hsv[..., 0] * (360 / 255), hsv[..., 1] / 255, hsv[..., 2] / 255
yy, xx = np.mgrid[0:H, 0:W]

# ------------------------------------------------------------------ vùng nước
HORIZON = 798                                                             # đường chân trời = tầm mắt máy ảnh
# Bờ xa: mép nước ở y = 806 phía trái, từ x = 700 hạ dần xuống 818 ở mép phải (bờ đá bên phải thấp hơn).
SHORE = (806, 700, 12 / 386, 12)                                          # y bên trái, x bắt đầu dốc, độ dốc, mức hạ tối đa
shore = SHORE[0] + np.clip((np.arange(W) - SHORE[1]) * SHORE[2], 0, SHORE[3])
below_shore = yy > (shore[None, :] + 4)

# Mép boong. Bên trong đa giác là thảm cỏ; ngoài nó, dưới đường bờ, là nước + lan can + mép thuyền.
DECK = [(330, 1049), (572, 1040), (600, 1044), (668, 1100), (778, 1215), (888, 1330), (996, 1448),
        (22, 1448), (56, 1380), (98, 1290), (164, 1196), (244, 1108), (296, 1066)]
deck = Image.new('L', (W, H), 0)
ImageDraw.Draw(deck).polygon(DECK, fill=255)
deck = np.asarray(deck) > 0
deck_dist = ndi.distance_transform_edt(~deck)
near_deck = deck_dist < 190

zone = below_shore & ~deck
cand = (sat < 0.125) & (val > 0.45)                                       # trắng / xám nhạt: lan can, hoặc nước phản chiếu trời
core = ndi.binary_opening((sat < 0.06) & (val > 0.90), iterations=1)      # lõi trắng sáng: chỉ lan can mới có
near_core = ndi.distance_transform_edt(~core) <= 6
pale_zone = (xx > 800) & (yy > 985)                                       # chỉ góc phải dưới mới có mảng nước phản chiếu trời
white = cand & (near_core | ~pale_zone)                                   # ngoài góc đó, mọi điểm trắng xám đều là lan can (kể cả đoạn khuất sáng)
red = ((hue < 22) | (hue > 328)) & (sat > 0.22) & near_deck               # thanh đỏ dọc mạn
blue_edge = (hue > 188) & (hue < 262) & (sat > 0.22) & near_deck          # dải sơn xanh dương ở mép boong
rope = (hue >= 22) & (hue < 44) & (sat > 0.18) & (val < 0.62) & (deck_dist < 60)   # dây thừng, gỗ
turf = (sat > 0.58) & (val > 0.70) & (deck_dist < 26)                     # tua cỏ nhân tạo thò ra ngoài mép
dark = (val < 0.20) & (deck_dist < 40)                                    # khe tối sát mép boong
edge_band = deck_dist < 14                                                # sát mép boong luôn là viền thảm, dải sơn, thanh đỡ
boat = white | red | blue_edge | rope | turf | dark | edge_band            # các phần của con thuyền nằm ngoài thảm cỏ


def clean(mask):
    """Bỏ nhiễu 1 px và các đốm nước lọt thỏm trong khung thuyền."""
    mask = ndi.binary_opening(mask, iterations=1)
    lab, n = ndi.label(mask)
    if n:
        sizes = ndi.sum(mask, lab, index=np.arange(1, n + 1))
        mask = np.isin(lab, 1 + np.nonzero(sizes >= 80)[0])
    return mask


def soften(mask):
    """Mép mềm, co nhẹ vào trong để lan can và mép thuyền đứng yên."""
    return np.clip((cv2.GaussianBlur(mask.astype(np.float32), (0, 0), 1.3) - 0.25) / 0.6, 0, 1)


# Chỗ cảnh phía sau lộ ra: toàn bộ phần trên đường bờ và mặt nước giữa các thanh lan can. Người không bị khoét ở đây vì
# lớp nguoi.png sẽ đặt đè lên; các phần của thuyền chỉ xét ở ngoài hình người (áo trắng dễ lẫn với lan can).
boat_only = ndi.binary_dilation(boat & (person < 0.3), iterations=2)
show_bin = clean(zone & ~boat_only) | ~below_shore
show = np.maximum(soften(show_bin), (yy <= shore[None, :] + 8).astype(np.float32))


def nearest_fill(img, known, sigma):
    """Mọi điểm ngoài `known` lấy màu của điểm `known` gần nhất, rồi làm mịn phần vừa lấp.
    Khi cảnh phía sau xê dịch vài px, chỗ lộ ra sau lan can hay sau mép hình người vẫn là màu nước, màu núi."""
    idx = ndi.distance_transform_edt(~known, return_distances=False, return_indices=True)
    filled = img[idx[0], idx[1]]
    soft = cv2.GaussianBlur(filled, (0, 0), sigma)
    k = cv2.GaussianBlur(known.astype(np.float32), (0, 0), 1.0)[..., None]
    return np.where(known[..., None], img, (soft * (1 - k) + filled * k).astype(np.uint8))



# ------------------------------------------------------------------ vùng trời
blue = (hue > 185) & (hue < 250) & (sat > 0.18) & (val > 0.72)            # đá khuất sáng cũng ngả lam nhưng tối hơn nhiều
cloud = (sat < 0.30) & (val > 0.78) & ((hue > 170) | (sat < 0.10))
skyish = np.pad((blue | cloud) & (yy < 520), 4, mode='edge')              # đệm mép để phép đóng không gặm hàng trên cùng
skyish = ndi.binary_closing(skyish, iterations=2)[4:-4, 4:-4]
lab, n = ndi.label(skyish)
top_ids = np.unique(lab[0])
sky_bin = ndi.binary_fill_holes(np.isin(lab, top_ids[top_ids > 0]))       # chỉ lấy mảng nối với mép trên của ảnh
sky_bin = ndi.binary_opening(np.pad(sky_bin, 4, mode='edge'), iterations=2)[4:-4, 4:-4]
dist_in = ndi.distance_transform_edt(np.pad(sky_bin, 40, mode='edge'))[40:-40, 40:-40]   # mép ảnh không tính là "đường núi"
sky = np.clip((dist_in - 3) / 22.0, 0, 1).astype(np.float32)             # mây chỉ trôi khi cách đường núi > 3 px, mạnh dần tới 25 px

# ------------------------------------------------------------------ người, tấm nền
pm = np.clip(cv2.GaussianBlur(person, (0, 0), 0.6), 0, 1)
# Tách mép mềm: ảnh = a * F + (1 - a) * B. F = màu của người (mép tóc không còn lẫn màu núi), B = màu cảnh phía sau.
F, B = estimate_foreground_ml(rgb.astype(np.float64) / 255, pm.astype(np.float64), return_background=True)
to8 = lambda v: np.clip(np.round(v * 255), 0, 255).astype(np.uint8)
base = np.where((pm > 0.002)[..., None], to8(B), rgb)
# Thân thuyền lấy màu của điểm cảnh gần nhất (sau lưng người đã có B nên tính là "đã biết").
known = ndi.binary_erosion(np.pad(show_bin, 2, mode='edge'), iterations=1)[2:-2, 2:-2]
plate = nearest_fill(base, known, 2.2)
# Lớp người: ở chỗ cảnh phía sau lộ ra dùng F (đặt lên tấm nền B); trên boong (đứng yên) giữ đúng ảnh gốc.
person_rgb = np.clip(np.round((show[..., None] * F + (1 - show[..., None]) * rgb / 255) * 255), 0, 255).astype(np.uint8)


def u8(m):
    return np.round(np.clip(m, 0, 1) * 255).astype(np.uint8)


images = {
    'anh': Image.fromarray(rgb),
    'nen': Image.fromarray(plate),
    'matna': Image.fromarray(np.dstack([u8(show), u8(sky), u8(pm)])),
    'nguoi': Image.fromarray(np.dstack([person_rgb, u8(pm)]), 'RGBA'),
}
urls = {}
for name, im in images.items():
    buf = io.BytesIO()
    im.save(buf, 'PNG', optimize=True)
    urls[name] = 'data:image/png;base64,' + base64.b64encode(buf.getvalue()).decode('ascii')
    if name != 'anh':
        with open(os.path.join(a.out, {'matna': 'mat-na'}.get(name, name) + '.png'), 'wb') as f:
            f.write(buf.getvalue())
with open(os.path.join(a.out, 'canh.js'), 'w', encoding='utf-8') as f:
    f.write('/* Sinh bởi tools/prep_canh.py — đừng sửa tay. Ảnh nền của cảnh "Toshi đồng hành" ở dạng data URL. */\n')
    f.write('window.CANH = ' + json.dumps({'size': [W, H], 'horizon': HORIZON, 'shore': list(SHORE), 'images': urls}) + ';\n')
print('cảnh lộ ra', round(float(show.mean()) * 100, 1), '% | nước', round(float((show_bin & below_shore).mean()) * 100, 1), '% | trời', round(float(sky.mean()) * 100, 1), '% | người',
      round(float((pm > 0.5).mean()) * 100, 2), '% | canh.js', round(os.path.getsize(os.path.join(a.out, 'canh.js')) / 1e6, 2), 'MB')

if a.xem:
    os.makedirs(a.xem, exist_ok=True)
    ov = rgb.astype(np.float32) / 255
    ov = ov * (1 - 0.6 * show[..., None]) + np.array([1, 0, 1], np.float32) * 0.6 * show[..., None]
    ov = ov * (1 - 0.6 * sky[..., None]) + np.array([1, 0.5, 0], np.float32) * 0.6 * sky[..., None]
    Image.fromarray(u8(ov)).save(os.path.join(a.xem, 'prep_matna.png'))
    Image.fromarray(plate).save(os.path.join(a.xem, 'prep_nen.png'))
