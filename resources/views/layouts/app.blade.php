
<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'CyberZone')</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            background: #0f1729;
            color: #fff;
            font-family: Arial, sans-serif;
        }

        nav {
            padding: 22px 8%;
            background: #101827;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            border-bottom: 1px solid #30334f;
        }

        .logo {
            font-size: 24px;
            font-weight: bold;
            color: white;
            text-decoration: none;
        }

        .logo span {
            color: #a78bfa;
        }

        .nav-links {
            display: flex;
            gap: 26px;
            flex-wrap: wrap;
        }

        .nav-links a {
            color: #cbd5e1;
            text-decoration: none;
            transition: color 0.2s;
        }

        .nav-links a:hover {
            color: #a78bfa;
        }

        .nav-account {
            position: relative;
            overflow-wrap: anywhere;
            max-width: 260px;
        }

        .nav-account summary {
            color: #c4b5fd;
            cursor: pointer;
        }

        .nav-account-menu {
            position: absolute;
            right: 0;
            top: calc(100% + 12px);
            z-index: 50;
            width: min(260px, calc(100vw - 40px));
            padding: 12px;
            display: flex;
            flex-direction: column;
            gap: 12px;
            background: #19233a;
            border: 1px solid #30334f;
            border-radius: 8px;
        }

        .nav-logout {
            padding: 0;
            background: transparent;
            border: 0;
            color: #cbd5e1;
            font: inherit;
            cursor: pointer;
        }

        .nav-logout:hover {
            color: #a78bfa;
        }

        .nav-links :is(a, summary, button):focus-visible {
            outline: 2px solid #c4b5fd;
            outline-offset: 4px;
        }

        main {
            flex: 1;
        }

        footer {
            background: #101827;
            padding: 40px 8% 20px;
            border-top: 1px solid #30334f;
        }

        .footer-columns {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 25px;
            margin-bottom: 30px;
        }

        footer h3 {
            margin-top: 0;
            font-size: 17px;
        }

        footer p, footer a {
            color: #94a3b8;
            font-size: 14px;
            text-decoration: none;
            line-height: 1.8;
        }

        footer a:hover {
            color: #a78bfa;
        }

        .copyright {
            border-top: 1px solid #30334f;
            padding-top: 20px;
            text-align: center;
            color: #94a3b8;
            font-size: 13px;
        }

        .site-page {
            width: calc(100% - 40px);
            max-width: 700px;
            margin: 60px auto;
            padding: 30px;
            background: #19233a;
            border: 1px solid #30334f;
            border-radius: 12px;
            overflow-wrap: anywhere;
        }

        .site-page h1 {
            color: #c4b5fd;
        }

        .site-page p,
        .site-page li {
            color: #cbd5e1;
            line-height: 1.8;
        }

        .site-button {
            display: inline-block;
            padding: 14px 24px;
            background: #7c3aed;
            color: white;
            border: none;
            border-radius: 8px;
            text-decoration: none;
            font: inherit;
            cursor: pointer;
        }

        .site-button:hover {
            background: #6d28d9;
        }

        .entry-field {
            margin-bottom: 24px;
        }

        .entry-field label {
            display: block;
            margin-bottom: 10px;
        }

        .entry-field input {
            width: 100%;
            padding: 14px;
            border: 1px solid #475569;
            border-radius: 8px;
            background: #101827;
            color: white;
            font: inherit;
        }

        .entry-field input:focus {
            outline: 2px solid #a78bfa;
            outline-offset: 2px;
        }

        .entry-field .entry-error {
            margin-top: 8px;
            color: #fb7185;
            font-size: 13px;
        }

        @media (max-width: 650px) {
            nav {
                flex-direction: column;
            }

            .nav-links {
                justify-content: center;
                gap: 15px;
            }

            .nav-account {
                width: 100%;
                max-width: none;
                text-align: center;
            }

            .nav-account-menu {
                position: static;
                width: 100%;
                margin-top: 12px;
            }

            .footer-columns {
                grid-template-columns: 1fr;
            }
        }
    </style>
    @vite('resources/js/app.js')
    @stack('styles')
</head>
<body>

    <nav>
        <a class="logo" href="{{ route('home') }}">
            CYBER<span>ZONE</span>
        </a>

        <div class="nav-links">
            <a href="{{ route('home') }}">Головна</a>
            <a href="{{ route('computers.index') }}">Комп'ютери</a>
            <a href="{{ route('home') }}#tariffs">Тарифи</a>
            <a href="{{ route('site.about') }}">Про застосунок</a>
            <a href="{{ route('site.say') }}">Говоримо привіт</a>
            <a href="{{ route('entry.form') }}">Форма</a>
            <a href="{{ route('country.index') }}">Країни</a>
            <a href="{{ route('contact.index') }}">Контакти</a>
            <a href="{{ route('blog.index') }}">Новини</a>

            @guest
                <a href="{{ route('login') }}">Вхід</a>
                <a href="{{ route('register') }}">Реєстрація</a>
            @endguest

            @auth
                <details class="nav-account">
                    <summary>{{ auth()->user()->name }}</summary>
                    <div class="nav-account-menu">
                        @hasanyrole('author|admin')
                        <a href="{{ route('dashboard') }}">Особистий кабінет</a>
                        @endhasanyrole
                        <a href="{{ route('profile.edit') }}">Профіль</a>
                        @can('viewAny', \App\Models\Blog::class)
                        <a href="{{ route('blog.admin') }}">Адміністрування новин</a>
                        @endcan
                        @role('admin')
                        <a href="{{ route('filters.index') }}">Керування мітками</a>
                        <a href="{{ route('users.index') }}">Користувачі</a>
                        @endrole
                        @can('viewStats')
                        <a href="{{ route('stats.pages') }}">Статистика</a>
                        @endcan
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button class="nav-logout" type="submit">Вихід</button>
                        </form>
                    </div>
                </details>
            @endauth
        </div>
    </nav>

    <main>
        @yield('content')
    </main>

    <footer>
        <div class="footer-columns">
            <div>
                <h3>CYBERZONE</h3>
                <p>Твій простір для гри.</p>
                <p>Комп'ютерний клуб нового покоління.</p>
            </div>

            <div>
                <h3>Навігація</h3>
                <p><a href="{{ route('home') }}">Головна</a></p>
                <p><a href="{{ route('home') }}#tariffs">Тарифи</a></p>
            </div>

            <div>
                <h3>Контакти</h3>
                <p>info@cyberzone.example</p>
                <p>Київ, Україна</p>
            </div>
        </div>

<div class="copyright">
    © {{ date('Y') }} CyberZone - Made by Vsevolod Yaremich | КПІ | РЕ-п41
    <p>Працює на Laravel, Composer і залишках мого терпіння :|</p>
</div>
    </footer>
<!--
    CyberZone - лабораторна робота №1

    Статус системи: працює.
    Статус студента: невідомий.
    Кількість витрачених нервових клітин: NULL.
    Причина: переповнення лічильника.

    TODO: Дожити до захисту ДКР.
-->
</body>
</html>
