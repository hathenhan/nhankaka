<?php

/*
|--------------------------------------------------------------------------
| Thông báo kiểm tra dữ liệu
|--------------------------------------------------------------------------
|
| Messages start with ":attribute", whose display names (capitalised) are
| listed in "attributes" at the end of this file.
|
*/

return [

    'accepted' => 'Bạn cần đồng ý với :attribute.',
    'accepted_if' => 'Bạn cần đồng ý với :attribute khi :other là :value.',
    'active_url' => ':attribute không phải là một đường dẫn hợp lệ.',
    'after' => ':attribute phải là ngày sau :date.',
    'after_or_equal' => ':attribute phải là ngày từ :date trở đi.',
    'alpha' => ':attribute chỉ được chứa chữ cái.',
    'alpha_dash' => ':attribute chỉ được chứa chữ cái, chữ số, dấu gạch ngang và gạch dưới.',
    'alpha_num' => ':attribute chỉ được chứa chữ cái và chữ số.',
    'any_of' => ':attribute không hợp lệ.',
    'array' => ':attribute phải là một danh sách.',
    'array_keys' => ':attribute chỉ được chứa các khóa: :values.',
    'ascii' => ':attribute chỉ được chứa chữ, số và ký hiệu không dấu.',
    'base64' => ':attribute phải được mã hóa Base64.',
    'before' => ':attribute phải là ngày trước :date.',
    'before_or_equal' => ':attribute phải là ngày từ :date trở về trước.',
    'between' => [
        'array' => ':attribute phải có từ :min đến :max mục.',
        'file' => ':attribute phải có dung lượng từ :min đến :max KB.',
        'numeric' => ':attribute phải nằm trong khoảng từ :min đến :max.',
        'string' => ':attribute phải dài từ :min đến :max ký tự.',
    ],
    'boolean' => ':attribute chỉ nhận giá trị có hoặc không.',
    'can' => ':attribute chứa giá trị bạn không được phép dùng.',
    'confirmed' => ':attribute nhập lại không khớp.',
    'contains' => ':attribute thiếu một giá trị bắt buộc.',
    'current_password' => 'Mật khẩu hiện tại không đúng.',
    'date' => ':attribute không phải là ngày hợp lệ.',
    'date_equals' => ':attribute phải là ngày :date.',
    'date_format' => ':attribute không đúng định dạng :format.',
    'decimal' => ':attribute phải có :decimal chữ số thập phân.',
    'declined' => ':attribute phải được từ chối.',
    'declined_if' => ':attribute phải được từ chối khi :other là :value.',
    'different' => ':attribute và :other phải khác nhau.',
    'digits' => ':attribute phải gồm đúng :digits chữ số.',
    'digits_between' => ':attribute phải gồm từ :min đến :max chữ số.',
    'dimensions' => ':attribute có kích thước ảnh không hợp lệ.',
    'distinct' => ':attribute bị trùng giá trị.',
    'doesnt_contain' => ':attribute không được chứa các giá trị sau: :values.',
    'doesnt_end_with' => ':attribute không được kết thúc bằng: :values.',
    'doesnt_start_with' => ':attribute không được bắt đầu bằng: :values.',
    'email' => ':attribute phải là một địa chỉ email hợp lệ.',
    'encoding' => ':attribute phải dùng bảng mã :encoding.',
    'ends_with' => ':attribute phải kết thúc bằng một trong các giá trị: :values.',
    'enum' => ':attribute đã chọn không hợp lệ.',
    'exists' => ':attribute đã chọn không tồn tại.',
    'extensions' => ':attribute phải có một trong các phần mở rộng: :values.',
    'file' => ':attribute phải là một tệp.',
    'filled' => ':attribute không được để trống.',
    'gt' => [
        'array' => ':attribute phải có nhiều hơn :value mục.',
        'file' => ':attribute phải có dung lượng lớn hơn :value KB.',
        'numeric' => ':attribute phải lớn hơn :value.',
        'string' => ':attribute phải dài hơn :value ký tự.',
    ],
    'gte' => [
        'array' => ':attribute phải có ít nhất :value mục.',
        'file' => ':attribute phải có dung lượng từ :value KB trở lên.',
        'numeric' => ':attribute phải từ :value trở lên.',
        'string' => ':attribute phải dài ít nhất :value ký tự.',
    ],
    'hex_color' => ':attribute phải là một mã màu hợp lệ.',
    'image' => ':attribute phải là một tệp hình ảnh.',
    'in' => ':attribute đã chọn không hợp lệ.',
    'in_array' => ':attribute phải có trong :other.',
    'in_array_keys' => ':attribute phải chứa ít nhất một trong các khóa: :values.',
    'integer' => ':attribute phải là số nguyên.',
    'ip' => ':attribute phải là một địa chỉ IP hợp lệ.',
    'ipv4' => ':attribute phải là một địa chỉ IPv4 hợp lệ.',
    'ipv6' => ':attribute phải là một địa chỉ IPv6 hợp lệ.',
    'json' => ':attribute phải là một chuỗi JSON hợp lệ.',
    'list' => ':attribute phải là một danh sách.',
    'lowercase' => ':attribute phải viết thường.',
    'lt' => [
        'array' => ':attribute phải có ít hơn :value mục.',
        'file' => ':attribute phải có dung lượng nhỏ hơn :value KB.',
        'numeric' => ':attribute phải nhỏ hơn :value.',
        'string' => ':attribute phải ngắn hơn :value ký tự.',
    ],
    'lte' => [
        'array' => ':attribute không được có quá :value mục.',
        'file' => ':attribute không được vượt quá :value KB.',
        'numeric' => ':attribute không được lớn hơn :value.',
        'string' => ':attribute không được dài quá :value ký tự.',
    ],
    'mac_address' => ':attribute phải là một địa chỉ MAC hợp lệ.',
    'max' => [
        'array' => ':attribute không được có quá :max mục.',
        'file' => ':attribute không được vượt quá :max KB.',
        'numeric' => ':attribute không được lớn hơn :max.',
        'string' => ':attribute không được dài quá :max ký tự.',
    ],
    'max_digits' => ':attribute không được có quá :max chữ số.',
    'mimes' => ':attribute phải là tệp thuộc loại: :values.',
    'mimetypes' => ':attribute phải là tệp thuộc loại: :values.',
    'min' => [
        'array' => ':attribute phải có ít nhất :min mục.',
        'file' => ':attribute phải có dung lượng tối thiểu :min KB.',
        'numeric' => ':attribute phải từ :min trở lên.',
        'string' => ':attribute phải có ít nhất :min ký tự.',
    ],
    'min_digits' => ':attribute phải có ít nhất :min chữ số.',
    'missing' => ':attribute không được gửi kèm.',
    'missing_if' => ':attribute không được gửi kèm khi :other là :value.',
    'missing_unless' => ':attribute không được gửi kèm trừ khi :other là :value.',
    'missing_with' => ':attribute không được gửi kèm khi có :values.',
    'missing_with_all' => ':attribute không được gửi kèm khi có đủ :values.',
    'multiple_of' => ':attribute phải là bội số của :value.',
    'not_in' => ':attribute đã chọn không hợp lệ.',
    'not_regex' => ':attribute không đúng định dạng.',
    'numeric' => ':attribute phải là một số.',
    'password' => [
        'letters' => ':attribute phải chứa ít nhất một chữ cái.',
        'mixed' => ':attribute phải chứa cả chữ hoa và chữ thường.',
        'numbers' => ':attribute phải chứa ít nhất một chữ số.',
        'symbols' => ':attribute phải chứa ít nhất một ký tự đặc biệt.',
        'uncompromised' => ':attribute này đã xuất hiện trong một vụ lộ dữ liệu. Vui lòng chọn mật khẩu khác.',
    ],
    'present' => ':attribute phải được gửi kèm.',
    'present_if' => ':attribute phải được gửi kèm khi :other là :value.',
    'present_unless' => ':attribute phải được gửi kèm trừ khi :other là :value.',
    'present_with' => ':attribute phải được gửi kèm khi có :values.',
    'present_with_all' => ':attribute phải được gửi kèm khi có đủ :values.',
    'prohibited' => ':attribute không được phép nhập.',
    'prohibited_if' => ':attribute không được phép nhập khi :other là :value.',
    'prohibited_if_accepted' => ':attribute không được phép nhập khi đã đồng ý :other.',
    'prohibited_if_declined' => ':attribute không được phép nhập khi đã từ chối :other.',
    'prohibited_unless' => ':attribute không được phép nhập trừ khi :other thuộc: :values.',
    'prohibits' => 'Khi đã nhập :attribute thì không được nhập :other.',
    'regex' => ':attribute không đúng định dạng.',
    'required' => 'Vui lòng nhập :attribute.',
    'required_array_keys' => ':attribute phải có đủ các mục: :values.',
    'required_if' => 'Vui lòng nhập :attribute khi :other là :value.',
    'required_if_accepted' => 'Vui lòng nhập :attribute khi đã đồng ý :other.',
    'required_if_declined' => 'Vui lòng nhập :attribute khi đã từ chối :other.',
    'required_unless' => 'Vui lòng nhập :attribute trừ khi :other thuộc: :values.',
    'required_with' => 'Vui lòng nhập :attribute khi đã nhập :values.',
    'required_with_all' => 'Vui lòng nhập :attribute khi đã nhập đủ :values.',
    'required_without' => 'Vui lòng nhập :attribute khi chưa nhập :values.',
    'required_without_all' => 'Vui lòng nhập :attribute khi chưa nhập mục nào trong: :values.',
    'same' => ':attribute và :other phải giống nhau.',
    'size' => [
        'array' => ':attribute phải có đúng :size mục.',
        'file' => ':attribute phải có dung lượng đúng :size KB.',
        'numeric' => ':attribute phải bằng :size.',
        'string' => ':attribute phải dài đúng :size ký tự.',
    ],
    'starts_with' => ':attribute phải bắt đầu bằng một trong các giá trị: :values.',
    'string' => ':attribute phải là một chuỗi ký tự.',
    'timezone' => ':attribute phải là một múi giờ hợp lệ.',
    'unique' => ':attribute này đã được sử dụng.',
    'uploaded' => ':attribute tải lên không thành công.',
    'uppercase' => ':attribute phải viết hoa.',
    'url' => ':attribute phải là một đường dẫn hợp lệ.',
    'ulid' => ':attribute phải là một mã ULID hợp lệ.',
    'uuid' => ':attribute phải là một mã UUID hợp lệ.',

    /*
    |--------------------------------------------------------------------------
    | Thông báo riêng cho từng trường
    |--------------------------------------------------------------------------
    */

    'custom' => [
        'phone' => [
            'regex' => 'Số điện thoại không hợp lệ. Vui lòng nhập số di động 10 chữ số, ví dụ 0981 580 000.',
        ],
        'customer_phone' => [
            'regex' => 'Số điện thoại không hợp lệ. Vui lòng nhập số di động 10 chữ số, ví dụ 0981 580 000.',
        ],
        'province_code' => [
            'required' => 'Vui lòng chọn Tỉnh/Thành phố.',
            'in' => 'Tỉnh/Thành phố đã chọn không hợp lệ.',
        ],
        'payment_method' => [
            'required' => 'Vui lòng chọn phương thức thanh toán.',
            'in' => 'Phương thức thanh toán đã chọn hiện không khả dụng.',
        ],
        'rating' => [
            'required' => 'Vui lòng chọn số sao đánh giá.',
        ],
        'terms' => [
            'accepted' => 'Bạn cần đồng ý với điều khoản mua hàng để tiếp tục.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Tên hiển thị của các trường
    |--------------------------------------------------------------------------
    */

    'attributes' => [
        // Khách hàng, liên hệ
        'name' => 'Họ và tên',
        'customer_name' => 'Họ và tên',
        'recipient_name' => 'Tên người nhận',
        'author_name' => 'Họ và tên',
        'phone' => 'Số điện thoại',
        'customer_phone' => 'Số điện thoại',
        'email' => 'Email',
        'customer_email' => 'Email',
        'login' => 'Email hoặc số điện thoại',
        'password' => 'Mật khẩu',
        'password_confirmation' => 'Mật khẩu nhập lại',
        'current_password' => 'Mật khẩu hiện tại',
        'new_password' => 'Mật khẩu mới',
        'remember' => 'Ghi nhớ đăng nhập',
        'terms' => 'Điều khoản mua hàng',

        // Địa chỉ
        'address_line' => 'Địa chỉ',
        'address' => 'Địa chỉ',
        'province_code' => 'Tỉnh/Thành phố',
        'province' => 'Tỉnh/Thành phố',
        'ward' => 'Phường/Xã',
        'is_default' => 'Địa chỉ mặc định',

        // Đơn hàng, giỏ hàng
        'note' => 'Ghi chú',
        'quantity' => 'Số lượng',
        'product_id' => 'Sản phẩm',
        'variant_id' => 'Phiên bản',
        'payment_method' => 'Phương thức thanh toán',
        'payment_option' => 'Hình thức thanh toán',
        'coupon_code' => 'Mã giảm giá',
        'code' => 'Mã',
        'order_code' => 'Mã đơn hàng',
        'wants_vat_invoice' => 'Yêu cầu xuất hóa đơn',
        'company_name' => 'Tên công ty',
        'company_tax_code' => 'Mã số thuế',
        'tax_code' => 'Mã số thuế',
        'company_address' => 'Địa chỉ công ty',

        // Thuê thiết bị
        'rental_plan_id' => 'Gói thuê',
        'rental_duration' => 'Thời gian thuê',
        'rental_start_date' => 'Ngày bắt đầu thuê',

        // Báo giá, tư vấn
        'need' => 'Nhu cầu',
        'message' => 'Nội dung',
        'subject' => 'Tiêu đề',

        // Trả góp
        'installment_plan_id' => 'Gói trả góp',
        'down_payment' => 'Số tiền trả trước',
        'tenor_months' => 'Kỳ hạn',

        // Đánh giá, hỏi đáp
        'rating' => 'Đánh giá',
        'content' => 'Nội dung',
        'images' => 'Hình ảnh',
        'images.*' => 'Hình ảnh',

        // Chung
        'title' => 'Tiêu đề',
        'slug' => 'Đường dẫn',
        'description' => 'Mô tả',
        'price' => 'Giá',
        'image' => 'Hình ảnh',
        'file' => 'Tệp',
        'date' => 'Ngày',
        'q' => 'Từ khóa tìm kiếm',
    ],

];
