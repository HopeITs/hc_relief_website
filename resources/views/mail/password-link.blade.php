<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<body style="font-family:Arial,sans-serif;color:#222;line-height:1.7">
    <p>{{ __('password.mail_hello', ['name' => $name]) }}</p>
    <p>{{ __('password.mail_body', ['minutes' => $minutes]) }}</p>
    <p><a href="{{ $url }}" style="display:inline-block;background:#BE1F24;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none">{{ __('password.mail_button') }}</a></p>
    <p style="font-size:12px;color:#666;word-break:break-all" dir="ltr">{{ $url }}</p>
    <p style="font-size:12px;color:#666">{{ __('password.mail_ignore') }}</p>
</body>
</html>
