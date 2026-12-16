"""Tách nhân vật khỏi ảnh nền, chạy tại chỗ bằng rembg (ảnh không gửi đi đâu).

    python3 tools/tach_nguoi.py <ảnh> <mặt nạ ra.png> [model]

model mặc định: birefnet-portrait. Mặt nạ ra là ảnh xám cùng cỡ với ảnh (trắng = người), dùng cho tools/prep_canh.py.
Cần: pip install "rembg[cpu]" (lần chạy đầu sẽ tải mô hình về thư mục REMBG_HOME, mặc định ~/.u2net).
"""
import sys
from PIL import Image
from rembg import new_session, remove

src, out = sys.argv[1], sys.argv[2]
model = sys.argv[3] if len(sys.argv) > 3 else 'birefnet-portrait'
im = Image.open(src).convert('RGB')
mask = remove(im, session=new_session(model), only_mask=True, post_process_mask=False)
mask.convert('L').save(out)
print(model, '->', out, mask.size)
