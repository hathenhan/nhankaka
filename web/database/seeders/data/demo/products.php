<?php

/**
 * Sample products for the new industries (is_demo = true). Plain data: DemoIndustrialSeeder
 * turns each row into specs, copy, FAQs, filters and rental plans by `family`.
 *
 * Common keys: slug, name, model (neutral generic code), category (own category slug), family
 * (SVG name and copy template), price / list (VND), request (price on request), p (family
 * parameters), rent (rental plans: [name, unit, price, min, max, deposit, includes]).
 */
$month3 = static fn (int $price, int $deposit): array => [
    ['Thuê theo tháng (3 tháng trở lên)', 'month', $price, 3, 36, $deposit, 'Giao lắp, bảo trì định kỳ, hỗ trợ kỹ thuật, đổi máy khi hỏng không do người dùng'],
    ['Thuê dài hạn (12 tháng trở lên)', 'month', (int) round($price * 0.88 / 10000) * 10000, 12, 60, $deposit, 'Giao lắp, bảo trì định kỳ, hỗ trợ kỹ thuật, đổi máy khi hỏng không do người dùng'],
];

$forkRent = static fn (int $day, int $month, int $deposit): array => [
    ['Thuê theo ngày', 'day', $day, 1, 30, $deposit, 'Xe kèm pin và sạc, kiểm tra trước khi giao'],
    ['Thuê theo tháng', 'month', $month, 1, 24, $deposit, 'Xe kèm pin và sạc, bảo trì định kỳ, hỗ trợ kỹ thuật tại kho'],
];

$batRent = static fn (int $month, int $deposit): array => [
    ['Thuê pin theo tháng', 'month', $month, 3, 36, $deposit, 'Bảo trì, kiểm tra BMS định kỳ, thay pin khi suy giảm dưới ngưỡng cam kết'],
];

return [
    // ---- Ice machines -------------------------------------------------------------------
    ['slug' => 'may-lam-da-vien-30kg-ice-v30', 'name' => 'Máy làm đá viên 30 kg/ngày ICE-V30', 'model' => 'ICE-V30', 'category' => 'may-lam-da-vien', 'family' => 'ice-cube', 'price' => 14500000, 'list' => 16900000,
        'p' => ['kg' => 30, 'kw' => 0.35, 'store' => 10, 'dims' => '420 x 500 x 800 mm', 'weight' => 38, 'cool' => 'Gió', 'gas' => 'R290', 'volt' => '220V / 1 pha', 'cube' => '22 x 22 x 22 mm'],
        'rent' => $month3(690000, 3000000)],
    ['slug' => 'may-lam-da-vien-60kg-ice-v60', 'name' => 'Máy làm đá viên 60 kg/ngày ICE-V60', 'model' => 'ICE-V60', 'category' => 'may-lam-da-vien', 'family' => 'ice-cube', 'price' => 24900000, 'list' => 28500000,
        'p' => ['kg' => 60, 'kw' => 0.55, 'store' => 20, 'dims' => '560 x 600 x 900 mm', 'weight' => 62, 'cool' => 'Gió', 'gas' => 'R290', 'volt' => '220V / 1 pha', 'cube' => '22 x 22 x 22 mm'],
        'rent' => $month3(1150000, 5000000)],
    ['slug' => 'may-lam-da-vien-120kg-ice-v120', 'name' => 'Máy làm đá viên 120 kg/ngày ICE-V120', 'model' => 'ICE-V120', 'category' => 'may-lam-da-vien', 'family' => 'ice-cube', 'price' => 42000000, 'list' => 47500000,
        'p' => ['kg' => 120, 'kw' => 0.95, 'store' => 45, 'dims' => '700 x 700 x 1.050 mm', 'weight' => 98, 'cool' => 'Gió', 'gas' => 'R404A', 'volt' => '220V / 1 pha', 'cube' => '22 x 22 x 22 mm'],
        'rent' => $month3(1900000, 8000000)],
    ['slug' => 'may-lam-da-vien-250kg-ice-v250', 'name' => 'Máy làm đá viên 250 kg/ngày ICE-V250', 'model' => 'ICE-V250', 'category' => 'may-lam-da-vien', 'family' => 'ice-cube', 'price' => 78000000, 'list' => 86000000,
        'p' => ['kg' => 250, 'kw' => 1.9, 'store' => 100, 'dims' => '900 x 760 x 1.700 mm', 'weight' => 190, 'cool' => 'Nước', 'gas' => 'R404A', 'volt' => '380V / 3 pha', 'cube' => '22 x 22 x 22 mm'],
        'rent' => $month3(3500000, 15000000)],
    ['slug' => 'may-lam-da-vien-500kg-ice-v500', 'name' => 'Máy làm đá viên 500 kg/ngày ICE-V500', 'model' => 'ICE-V500', 'category' => 'may-lam-da-vien', 'family' => 'ice-cube', 'price' => 139000000, 'list' => 152000000,
        'p' => ['kg' => 500, 'kw' => 3.6, 'store' => 250, 'dims' => '1.250 x 900 x 1.900 mm', 'weight' => 360, 'cool' => 'Nước', 'gas' => 'R404A', 'volt' => '380V / 3 pha', 'cube' => '22 x 22 x 22 mm'],
        'rent' => $month3(6200000, 28000000)],
    ['slug' => 'may-lam-da-vay-300kg-ice-f300', 'name' => 'Máy làm đá vảy 300 kg/ngày ICE-F300', 'model' => 'ICE-F300', 'category' => 'may-lam-da-vay', 'family' => 'ice-flake', 'price' => 96000000, 'list' => 105000000,
        'p' => ['kg' => 300, 'kw' => 2.1, 'store' => 150, 'dims' => '1.000 x 800 x 1.300 mm', 'weight' => 230, 'cool' => 'Nước', 'gas' => 'R404A', 'volt' => '380V / 3 pha', 'cube' => 'Vảy dày 1,5–2,5 mm'],
        'rent' => $month3(4200000, 19000000)],
    ['slug' => 'may-lam-da-vay-1-tan-ice-f1000', 'name' => 'Máy làm đá vảy 1 tấn/ngày ICE-F1000', 'model' => 'ICE-F1000', 'category' => 'may-lam-da-vay', 'family' => 'ice-flake', 'price' => 215000000, 'list' => 235000000,
        'p' => ['kg' => 1000, 'kw' => 6.2, 'store' => 500, 'dims' => '1.400 x 1.100 x 1.700 mm', 'weight' => 520, 'cool' => 'Nước', 'gas' => 'R404A', 'volt' => '380V / 3 pha', 'cube' => 'Vảy dày 1,5–2,5 mm'],
        'rent' => $month3(8800000, 42000000)],
    ['slug' => 'may-lam-da-mini-de-ban-ice-m12', 'name' => 'Máy làm đá mini để bàn ICE-M12', 'model' => 'ICE-M12', 'category' => 'may-lam-da-mini', 'family' => 'ice-mini', 'price' => 8900000, 'list' => 10500000,
        'p' => ['kg' => 12, 'kw' => 0.16, 'store' => 2, 'dims' => '340 x 440 x 380 mm', 'weight' => 14, 'cool' => 'Gió', 'gas' => 'R600a', 'volt' => '220V / 1 pha', 'cube' => '18 x 20 mm'],
        'rent' => [['Thuê theo tháng', 'month', 420000, 1, 24, 1500000, 'Giao lắp, hỗ trợ kỹ thuật, đổi máy khi hỏng không do người dùng']]],

    // ---- Electric forklifts -------------------------------------------------------------
    ['slug' => 'xe-nang-tay-dien-1-5-tan-flt-pt15', 'name' => 'Xe nâng tay điện 1,5 tấn FLT-PT15', 'model' => 'FLT-PT15', 'category' => 'xe-nang-tay-dien', 'family' => 'forklift-pallet', 'price' => 54000000, 'list' => 60000000,
        'p' => ['t' => 1.5, 'lift' => '0,2 m', 'height' => 0.2, 'volt' => 24, 'ah' => 20, 'fork' => '1.150 x 540 mm', 'speed' => '4,5 km/h', 'weight' => 140, 'type' => 'Xe nâng tay điện đi bộ', 'drive' => 'Động cơ DC 0,75 kW'],
        'rent' => $forkRent(350000, 6500000, 15000000)],
    ['slug' => 'xe-nang-tay-dien-2-tan-flt-pt20', 'name' => 'Xe nâng tay điện 2 tấn FLT-PT20', 'model' => 'FLT-PT20', 'category' => 'xe-nang-tay-dien', 'family' => 'forklift-pallet', 'price' => 62000000, 'list' => 69000000,
        'p' => ['t' => 2.0, 'lift' => '0,2 m', 'height' => 0.2, 'volt' => 24, 'ah' => 20, 'fork' => '1.150 x 540 mm', 'speed' => '5 km/h', 'weight' => 165, 'type' => 'Xe nâng tay điện đi bộ', 'drive' => 'Động cơ DC 0,9 kW'],
        'rent' => $forkRent(420000, 7500000, 18000000)],
    ['slug' => 'xe-nang-stacker-1-tan-flt-st10', 'name' => 'Xe nâng stacker điện 1 tấn nâng cao 3 m FLT-ST10', 'model' => 'FLT-ST10', 'category' => 'xe-nang-stacker', 'family' => 'forklift-stacker', 'price' => 88000000, 'list' => 96000000,
        'p' => ['t' => 1.0, 'lift' => '3,0 m', 'height' => 3.0, 'volt' => 24, 'ah' => 100, 'fork' => '1.150 x 560 mm', 'speed' => '4,5 km/h', 'weight' => 520, 'type' => 'Stacker điện đi bộ', 'drive' => 'Động cơ DC 1,2 kW, bơm 2,0 kW'],
        'rent' => $forkRent(650000, 11000000, 25000000)],
    ['slug' => 'xe-nang-stacker-1-5-tan-flt-st15', 'name' => 'Xe nâng stacker điện 1,5 tấn nâng cao 3,5 m FLT-ST15', 'model' => 'FLT-ST15', 'category' => 'xe-nang-stacker', 'family' => 'forklift-stacker', 'price' => 115000000, 'list' => 126000000,
        'p' => ['t' => 1.5, 'lift' => '3,5 m', 'height' => 3.5, 'volt' => 24, 'ah' => 150, 'fork' => '1.150 x 560 mm', 'speed' => '5 km/h', 'weight' => 640, 'type' => 'Stacker điện đứng lái', 'drive' => 'Động cơ DC 1,5 kW, bơm 3,0 kW'],
        'rent' => $forkRent(800000, 14000000, 32000000)],
    ['slug' => 'xe-nang-reach-truck-1-6-tan-flt-rt16', 'name' => 'Xe nâng điện đứng lái reach truck 1,6 tấn FLT-RT16', 'model' => 'FLT-RT16', 'category' => 'xe-nang-dien-dung-lai', 'family' => 'forklift-reach', 'price' => 520000000, 'list' => 560000000,
        'p' => ['t' => 1.6, 'lift' => '6,0 m', 'height' => 6.0, 'volt' => 48, 'ah' => 400, 'fork' => '1.070 x 100 mm', 'speed' => '9 km/h', 'weight' => 2650, 'type' => 'Reach truck đứng lái', 'drive' => 'Động cơ AC 4,5 kW, bơm 8,0 kW'],
        'rent' => $forkRent(2400000, 42000000, 90000000)],
    ['slug' => 'xe-nang-reach-truck-2-tan-flt-rt20', 'name' => 'Xe nâng điện đứng lái reach truck 2 tấn FLT-RT20', 'model' => 'FLT-RT20', 'category' => 'xe-nang-dien-dung-lai', 'family' => 'forklift-reach', 'price' => 0, 'list' => null, 'request' => true,
        'p' => ['t' => 2.0, 'lift' => '7,5 m', 'height' => 7.5, 'volt' => 48, 'ah' => 500, 'fork' => '1.070 x 120 mm', 'speed' => '10 km/h', 'weight' => 3100, 'type' => 'Reach truck đứng lái', 'drive' => 'Động cơ AC 5,5 kW, bơm 10 kW'],
        'rent' => $forkRent(3000000, 52000000, 110000000)],
    ['slug' => 'xe-nang-dien-ngoi-lai-1-5-tan-flt-sd15', 'name' => 'Xe nâng điện ngồi lái 1,5 tấn FLT-SD15', 'model' => 'FLT-SD15', 'category' => 'xe-nang-dien-ngoi-lai', 'family' => 'forklift-seated', 'price' => 295000000, 'list' => 318000000,
        'p' => ['t' => 1.5, 'lift' => '3,0 m', 'height' => 3.0, 'volt' => 48, 'ah' => 300, 'fork' => '1.070 x 122 mm', 'speed' => '12 km/h', 'weight' => 2750, 'type' => 'Xe nâng điện ngồi lái 3 bánh', 'drive' => 'Động cơ AC 5,0 kW, bơm 8,0 kW'],
        'rent' => $forkRent(1900000, 32000000, 70000000)],
    ['slug' => 'xe-nang-dien-ngoi-lai-2-5-tan-flt-sd25', 'name' => 'Xe nâng điện ngồi lái 2,5 tấn FLT-SD25', 'model' => 'FLT-SD25', 'category' => 'xe-nang-dien-ngoi-lai', 'family' => 'forklift-seated', 'price' => 385000000, 'list' => 412000000,
        'p' => ['t' => 2.5, 'lift' => '3,0 m', 'height' => 3.0, 'volt' => 48, 'ah' => 500, 'fork' => '1.070 x 122 mm', 'speed' => '14 km/h', 'weight' => 3900, 'type' => 'Xe nâng điện ngồi lái 4 bánh', 'drive' => 'Động cơ AC 8,0 kW, bơm 12 kW'],
        'rent' => $forkRent(2500000, 42000000, 95000000)],
    ['slug' => 'xe-nang-dien-ngoi-lai-3-5-tan-flt-sd35', 'name' => 'Xe nâng điện ngồi lái 3,5 tấn FLT-SD35', 'model' => 'FLT-SD35', 'category' => 'xe-nang-dien-ngoi-lai', 'family' => 'forklift-seated', 'price' => 0, 'list' => null, 'request' => true,
        'p' => ['t' => 3.5, 'lift' => '3,0 m', 'height' => 3.0, 'volt' => 80, 'ah' => 560, 'fork' => '1.220 x 150 mm', 'speed' => '16 km/h', 'weight' => 5200, 'type' => 'Xe nâng điện ngồi lái 4 bánh', 'drive' => 'Động cơ AC 11 kW, bơm 15 kW'],
        'rent' => $forkRent(3400000, 58000000, 130000000)],

    // ---- Forklift batteries and chargers ---------------------------------------------------
    ['slug' => 'pin-lithium-xe-nang-24v-100ah-bat-l24-100', 'name' => 'Pin lithium LiFePO4 xe nâng 24V 100Ah BAT-L24-100', 'model' => 'BAT-L24-100', 'category' => 'pin-lithium-xe-nang', 'family' => 'battery-lithium', 'price' => 18500000, 'list' => 20900000,
        'p' => ['v' => 24, 'ah' => 100, 'cycles' => 3500, 'dims' => '480 x 230 x 310 mm', 'weight' => 36, 'charge' => '2 giờ (sạc 50A)', 'tech' => 'LiFePO4'],
        'rent' => $batRent(520000, 4000000)],
    ['slug' => 'pin-lithium-xe-nang-24v-200ah-bat-l24-200', 'name' => 'Pin lithium LiFePO4 xe nâng 24V 200Ah BAT-L24-200', 'model' => 'BAT-L24-200', 'category' => 'pin-lithium-xe-nang', 'family' => 'battery-lithium', 'price' => 32000000, 'list' => 36000000,
        'p' => ['v' => 24, 'ah' => 200, 'cycles' => 3500, 'dims' => '650 x 280 x 380 mm', 'weight' => 68, 'charge' => '2,5 giờ (sạc 80A)', 'tech' => 'LiFePO4'],
        'rent' => $batRent(880000, 7000000)],
    ['slug' => 'pin-lithium-xe-nang-48v-300ah-bat-l48-300', 'name' => 'Pin lithium LiFePO4 xe nâng 48V 300Ah BAT-L48-300', 'model' => 'BAT-L48-300', 'category' => 'pin-lithium-xe-nang', 'family' => 'battery-lithium', 'price' => 98000000, 'list' => 108000000,
        'p' => ['v' => 48, 'ah' => 300, 'cycles' => 4000, 'dims' => '950 x 520 x 480 mm', 'weight' => 205, 'charge' => '2,5 giờ (sạc 100A)', 'tech' => 'LiFePO4'],
        'rent' => $batRent(2700000, 20000000)],
    ['slug' => 'pin-lithium-xe-nang-48v-450ah-bat-l48-450', 'name' => 'Pin lithium LiFePO4 xe nâng 48V 450Ah BAT-L48-450', 'model' => 'BAT-L48-450', 'category' => 'pin-lithium-xe-nang', 'family' => 'battery-lithium', 'price' => 142000000, 'list' => 156000000,
        'p' => ['v' => 48, 'ah' => 450, 'cycles' => 4000, 'dims' => '1.050 x 560 x 520 mm', 'weight' => 305, 'charge' => '3 giờ (sạc 120A)', 'tech' => 'LiFePO4'],
        'rent' => $batRent(3900000, 28000000)],
    ['slug' => 'pin-lithium-xe-nang-80v-400ah-bat-l80-400', 'name' => 'Pin lithium LiFePO4 xe nâng 80V 400Ah BAT-L80-400', 'model' => 'BAT-L80-400', 'category' => 'pin-lithium-xe-nang', 'family' => 'battery-lithium', 'price' => 205000000, 'list' => 224000000,
        'p' => ['v' => 80, 'ah' => 400, 'cycles' => 4000, 'dims' => '1.180 x 700 x 600 mm', 'weight' => 520, 'charge' => '3 giờ (sạc 120A)', 'tech' => 'LiFePO4'],
        'rent' => $batRent(5600000, 40000000)],
    ['slug' => 'pin-lithium-xe-nang-80v-600ah-bat-l80-600', 'name' => 'Pin lithium LiFePO4 xe nâng 80V 600Ah BAT-L80-600', 'model' => 'BAT-L80-600', 'category' => 'pin-lithium-xe-nang', 'family' => 'battery-lithium', 'price' => 295000000, 'list' => 322000000,
        'p' => ['v' => 80, 'ah' => 600, 'cycles' => 4000, 'dims' => '1.320 x 760 x 640 mm', 'weight' => 760, 'charge' => '4 giờ (sạc 150A)', 'tech' => 'LiFePO4'],
        'rent' => $batRent(8100000, 58000000)],
    ['slug' => 'binh-ac-quy-xe-nang-48v-500ah-bat-a48-500', 'name' => 'Bình ắc quy axit-chì xe nâng 48V 500Ah BAT-A48-500', 'model' => 'BAT-A48-500', 'category' => 'binh-ac-quy-xe-nang', 'family' => 'battery-lead', 'price' => 68000000, 'list' => 74000000,
        'p' => ['v' => 48, 'ah' => 500, 'cycles' => 1500, 'dims' => '1.020 x 640 x 600 mm', 'weight' => 1020, 'charge' => '8 giờ', 'tech' => 'Axit-chì'],
        'rent' => $batRent(1900000, 14000000)],
    ['slug' => 'bo-sac-pin-xe-nang-48v-100a-chg-48-100', 'name' => 'Bộ sạc pin xe nâng 48V 100A CHG-48-100', 'model' => 'CHG-48-100', 'category' => 'sac-pin-xe-nang', 'family' => 'charger', 'price' => 14500000, 'list' => 16200000,
        'p' => ['v' => 48, 'a' => 100, 'dims' => '520 x 300 x 450 mm', 'weight' => 28],
        'rent' => []],

    // ---- Small massage devices ---------------------------------------------------------------
    ['slug' => 'sung-massage-cam-tay-6-dau-mg-60', 'name' => 'Súng massage cầm tay 6 đầu MG-60', 'model' => 'MG-60', 'category' => 'sung-massage', 'family' => 'massage-gun', 'price' => 990000, 'list' => 1390000,
        'p' => ['w' => 30, 'levels' => 30, 'heads' => 6, 'mah' => 2500, 'time' => '6 giờ', 'weight' => 780, 'name' => 'Súng massage'], 'rent' => []],
    ['slug' => 'sung-massage-mini-mg-20', 'name' => 'Súng massage mini bỏ túi MG-20', 'model' => 'MG-20', 'category' => 'sung-massage', 'family' => 'massage-gun', 'price' => 590000, 'list' => 790000,
        'p' => ['w' => 15, 'levels' => 6, 'heads' => 4, 'mah' => 1500, 'time' => '4 giờ', 'weight' => 420, 'name' => 'Súng massage mini'], 'rent' => []],
    ['slug' => 'may-massage-chan-tui-khi-hong-ngoai-ft-30', 'name' => 'Máy massage chân túi khí hồng ngoại FT-30', 'model' => 'FT-30', 'category' => 'may-massage-chan', 'family' => 'massage-foot', 'price' => 2490000, 'list' => 2990000,
        'p' => ['w' => 80, 'modes' => 8, 'type' => 'Túi khí kết hợp con lăn và nhiệt hồng ngoại', 'weight' => 6.5, 'name' => 'Máy massage chân'], 'rent' => []],
    ['slug' => 'bon-ngam-chan-massage-co-nhiet-ft-12', 'name' => 'Bồn ngâm chân massage có nhiệt FT-12', 'model' => 'FT-12', 'category' => 'may-massage-chan', 'family' => 'massage-foot', 'price' => 790000, 'list' => 990000,
        'p' => ['w' => 500, 'modes' => 4, 'type' => 'Bồn ngâm chân giữ nhiệt, bọt khí và con lăn', 'weight' => 3.2, 'name' => 'Bồn ngâm chân massage'], 'rent' => []],
    ['slug' => 'may-massage-ban-chan-xung-dien-ft-08', 'name' => 'Máy massage bàn chân xung điện EMS FT-08', 'model' => 'FT-08', 'category' => 'may-massage-chan', 'family' => 'massage-foot', 'price' => 1290000, 'list' => 1590000,
        'p' => ['w' => 20, 'modes' => 6, 'type' => 'Tấm xung điện EMS 6 chế độ, pin sạc', 'weight' => 1.4, 'name' => 'Máy massage bàn chân'], 'rent' => []],
    ['slug' => 'goi-massage-hong-ngoai-xe-hoi-pl-05', 'name' => 'Gối massage hồng ngoại dùng trên xe hơi PL-05', 'model' => 'PL-05', 'category' => 'goi-massage', 'family' => 'massage-pillow', 'price' => 449000, 'list' => 590000,
        'p' => ['w' => 24, 'modes' => 3, 'type' => 'Gối massage 8 con lăn, nhiệt hồng ngoại, dùng điện xe 12V và điện nhà', 'weight' => 1.1, 'name' => 'Gối massage'], 'rent' => []],

    // ---- Other health products needed for a complete catalogue --------------------------------
    ['slug' => 'phong-xong-hoi-hong-ngoai-2-nguoi-sh-02', 'name' => 'Phòng xông hơi hồng ngoại 2 người SH-02', 'model' => 'SH-02', 'category' => 'phong-xong-hoi', 'family' => 'sauna-room', 'price' => 32500000, 'list' => 36900000,
        'p' => ['people' => 2, 'type' => 'Hồng ngoại', 'dims' => '1.200 x 1.000 x 1.900 mm', 'kw' => 2.4, 'wood' => 'Gỗ hemlock', 'weight' => 190, 'temp' => '45–65°C'], 'rent' => []],
    ['slug' => 'phong-xong-hoi-kho-4-nguoi-sk-04', 'name' => 'Phòng xông hơi khô 4 người gỗ hemlock SK-04', 'model' => 'SK-04', 'category' => 'phong-xong-hoi', 'family' => 'sauna-room', 'price' => 58000000, 'list' => 64000000,
        'p' => ['people' => 4, 'type' => 'Xông khô', 'dims' => '1.800 x 1.500 x 2.000 mm', 'kw' => 6.0, 'wood' => 'Gỗ hemlock', 'weight' => 420, 'temp' => '70–95°C'], 'rent' => []],
    ['slug' => 'ghe-tap-gap-bung-da-nang-gb-05', 'name' => 'Ghế tập gập bụng đa năng GB-05', 'model' => 'GB-05', 'category' => 'dung-cu-the-thao', 'family' => 'fitness-gear', 'price' => 1490000, 'list' => 1890000,
        'p' => ['load' => 120, 'dims' => '1.200 x 520 x 420 mm', 'weight' => 11, 'levels' => 6, 'name' => 'Ghế tập gập bụng'], 'rent' => []],
    ['slug' => 'con-lan-tap-bung-banh-doi-cl-02', 'name' => 'Con lăn tập bụng bánh đôi CL-02', 'model' => 'CL-02', 'category' => 'dung-cu-the-thao', 'family' => 'fitness-gear', 'price' => 299000, 'list' => 399000,
        'p' => ['load' => 150, 'dims' => '350 x 180 x 180 mm', 'weight' => 1.2, 'levels' => 1, 'name' => 'Con lăn tập bụng'], 'rent' => []],
    ['slug' => 'xe-dap-phuc-hoi-chuc-nang-de-ban-rb-10', 'name' => 'Xe đạp phục hồi chức năng để bàn RB-10', 'model' => 'RB-10', 'category' => 'xe-dap-tap-phuc-hoi-chuc-nang', 'family' => 'rehab-bike', 'price' => 1290000, 'list' => 1590000,
        'p' => ['load' => 100, 'levels' => 8, 'dims' => '440 x 360 x 300 mm', 'weight' => 6, 'type' => 'Đạp chân và tay, để bàn hoặc để sàn', 'back' => false], 'rent' => []],
    ['slug' => 'xe-dap-phuc-hoi-chuc-nang-co-tua-lung-rb-20', 'name' => 'Xe đạp phục hồi chức năng có tựa lưng RB-20', 'model' => 'RB-20', 'category' => 'xe-dap-tap-phuc-hoi-chuc-nang', 'family' => 'rehab-bike', 'price' => 4890000, 'list' => 5690000,
        'p' => ['load' => 130, 'levels' => 16, 'dims' => '880 x 520 x 1.020 mm', 'weight' => 19, 'type' => 'Xe đạp có tựa lưng và tay vịn, kháng lực từ', 'back' => true], 'rent' => []],
];
