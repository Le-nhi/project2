<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

use App\Repositories\CustomerRepository;
use App\Models\Customer;
use App\Models\CustomerAuth;
use App\Models\CustomerDetail;
use Carbon\Carbon;

use Redirect, Response, Config;
use Mail;
use App\Mail\MailNotify;

use Session;
use Hash;
use DB;

class AuthController extends Controller
{
    protected $customer;
    protected $customer_auth;
    protected $customer_detail;

    public function __construct(Customer $customer, CustomerAuth $customer_auth, CustomerDetail $customer_detail)
    {
        $this->customer        = new CustomerRepository($customer);
        $this->customer_auth   = new CustomerRepository($customer_auth);
        $this->customer_detail = new CustomerRepository($customer_detail);
    }

    public function register(Request $request)
    {
        // Validate đầu vào
        $request->validate([
            'name'     => 'required|string|max:255',
            'email'    => 'required|email|max:255',
            'phone'    => 'required|string|max:20',
            'password' => 'required|string|min:6',
        ]);

        if ($this->customer_auth->check_email($request->email)) {
            return redirect()->back()->with('error', 'Email đã tồn tại!!');
        }

        // Tạo tài khoản auth
        $secret_key = mt_rand(1, 9999999);
        $data_auth = [
            "secret_key" => $secret_key,
            "email"      => $request->email,
            "password"   => Hash::make($request->password),
        ];
        $auth_register = $this->customer_auth->create($data_auth);

        // Tạo thông tin chi tiết khách hàng
        $data_detail = [
            "customer_id" => $auth_register->id,
            "name"        => $request->name,
            "phone"       => $request->phone,
        ];
        $this->customer_detail->create($data_detail);

        // Đăng ký thành công → tự động đăng nhập
        Cookie::queue(Cookie::forget('_token_'));
        $tokenAuth = $auth_register->id . '$' . Hash::make($auth_register->id . '$' . $secret_key);
        Cookie::queue('_token_', $tokenAuth, 2628000);

        return redirect()->route('customer.view.profile')->with('success', 'Đăng ký thành công!');
    }

    public function forgot(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
        ]);

        $check_email = $this->customer_auth->check_email($request->email);

        if ($check_email) {
            $user_info   = $this->customer_auth->get_profile_email($request->email);
            $verify_code = mt_rand(1, 9999999);

            $this->customer_auth->update(['verify_code' => $verify_code], $user_info->id);

            $code  = Hash::make($verify_code);
            $email = $request->email;
            $url   = route('customer.reset', ['code' => $code, 'email' => $email]);

            Mail::send('email-forgot', ['url' => $url], function ($message) use ($email) {
                $message->from('techchat2110@gmail.com', 'Ekka store');
                $message->to($email)->subject('Ekka store khôi phục mật khẩu!');
            });

            return redirect()->back()->with('success', 'Đường dẫn đổi mật khẩu đã được gửi về Email.');
        }

        return redirect()->back()->with('error', 'Email không tồn tại');
    }

    public function reset(Request $request)
    {
        $request->validate([
            'email'    => 'required|email',
            'code'     => 'required',
            'password' => 'required|string|min:6',
        ]);

        $check_email = $this->customer_auth->check_email($request->email);

        if ($check_email) {
            $user_info   = $this->customer_auth->get_profile_email($request->email);
            $verify_code = $user_info->verify_code;

            if (!$verify_code) {
                return redirect()->route('customer.view.forgot')->with('error', 'Mã xác nhận không hợp lệ hoặc đã hết hạn');
            }

            if (Hash::check($verify_code, $request->code)) {
                $secret_key = mt_rand(1, 9999999);
                $data = [
                    'secret_key'  => $secret_key,
                    'password'    => Hash::make($request->password),
                    'verify_code' => null, // Xoá verify_code sau khi dùng
                ];
                $this->customer_auth->update($data, $user_info->id);

                Cookie::queue(Cookie::forget('_token_'));
                $tokenAuth = $user_info->id . '$' . Hash::make($user_info->id . '$' . $secret_key);
                Cookie::queue('_token_', $tokenAuth, 2628000);

                return redirect()->route('customer.view.profile')->with('success', 'Đổi mật khẩu thành công!');
            }

            return redirect()->route('customer.view.forgot')->with('error', 'Mã xác nhận không đúng hoặc đã hết hạn');
        }

        return redirect()->back()->with('error', 'Email không tồn tại');
    }

    public function login(Request $request)
    {
        $request->validate([
            'email'    => 'required|email',
            'password' => 'required',
        ]);

        $customer_id = $this->customer_auth->check_login($request);

        if ($customer_id) {
            Cookie::queue(Cookie::forget('_token_'));
            Cookie::queue('_token_', $this->customer_auth->createTokenClient($customer_id), 2628000);
            return redirect()->route('customer.view.profile')->with('success', 'Đăng nhập thành công');
        }

        return redirect()->back()->with('error_login', 'Tên tài khoản hoặc mật khẩu không chính xác');
    }

    public function logout(Request $request)
    {
        Cookie::queue(Cookie::forget('_token_'));
        return redirect()->route('customer.view.login')->with('success_logout', 'Đăng xuất thành công');
    }
}