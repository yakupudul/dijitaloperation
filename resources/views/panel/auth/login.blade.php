<!DOCTYPE html>
<html lang="tr" class="h-full">

<head>
    @include('panel.layouts.head', ['title' => 'Giriş'])
</head>

<body class="ui2 min-h-full bg-white font-outfit text-gray-900 antialiased">
    <main class="flex min-h-screen flex-col items-center justify-center px-4 py-12">
        <div class="card w-full max-w-[400px] p-7  sm:p-9">
            <p class="flex items-center gap-2.5"><img src="/images/app/icon-192.png" alt="" width="32" height="32" class="h-8 w-8 rounded-lg"><span class="font-brand text-[19px] font-semibold text-gray-900">Moximu</span></p>
            <h1 class="mt-7 text-[26px] leading-[34px] font-semibold tracking-[-0.03em] text-gray-900">Giriş yapın</h1>
            <p class="mt-1 text-[15px] text-gray-600">Adaylarınız, raporlarınız, faturalarınız ve bizden istekleriniz tek yerde.</p>

            <form method="POST" action="{{ route('panel.login.store') }}" class="mt-7 space-y-4">
                @csrf
                <label class="block">
                    <span class="text-sm font-medium text-gray-700">E-posta</span>
                    <input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username"
                        class="mt-1.5 h-11 w-full rounded-lg border border-gray-200 bg-white px-3 text-base text-gray-900 outline-none focus:border-primary focus:ring-2 focus:ring-primary/15 sm:text-sm" />
                    @error('email')
                        <span class="mt-1 block text-[13px] text-error-600" role="alert">{{ $message }}</span>
                    @enderror
                </label>
                <label class="block">
                    <span class="text-sm font-medium text-gray-700">Şifre</span>
                    <input type="password" name="password" required autocomplete="current-password"
                        class="mt-1.5 h-11 w-full rounded-lg border border-gray-200 bg-white px-3 text-base text-gray-900 outline-none focus:border-primary focus:ring-2 focus:ring-primary/15 sm:text-sm" />
                    @error('password')
                        <span class="mt-1 block text-[13px] text-error-600" role="alert">{{ $message }}</span>
                    @enderror
                </label>
                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="remember" value="1" @checked(old('remember')) class="size-4 rounded border-gray-300 text-primary focus:ring-primary/20" />
                    <span>Bu cihazda beni hatırla</span>
                </label>
                <button type="submit" class="btn-primary h-11! w-full text-sm!">Giriş yap</button>
            </form>
        </div>
        <details class="mt-5 w-full max-w-[400px] px-1 text-sm text-gray-600" data-panel-forgot>
            <summary class="cursor-pointer font-medium text-gray-900">Şifrenizi mi unuttunuz?</summary>
            <ol class="mt-2 list-decimal space-y-1 pl-5">
                <li>Kliniğinizdeki panel yöneticisine haber verin.</li>
                <li>Yönetici Ekip ekranında adınızın yanındaki “Şifre ver”e basar ve size geçici bir şifre iletir.</li>
                <li>O şifreyle girince kendi şifrenizi yeniden belirlersiniz.</li>
            </ol>
            <p class="mt-2">Yönetici sizseniz Moximu'ya yazın, şifrenizi biz yenileriz.</p>
        </details>
    </main>
</body>

</html>
