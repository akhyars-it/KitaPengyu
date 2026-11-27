<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') — {{ config('app.name', 'Rumah') }}</title>
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <meta name="theme-color" content="#FAF9F6">
    <style>
        * {
            box-sizing: border-box;
        }

        html, body {
            margin: 0;
            padding: 0;
            min-height: 100%;
        }

        body {
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            background: #FAF9F6;
            color: #1C1917;
            -webkit-font-smoothing: antialiased;
        }

        .shell {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 32px 20px;
        }

        .stack {
            width: 100%;
            max-width: 420px;
            text-align: center;
        }

        .brand {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 28px;
            text-decoration: none;
            color: inherit;
        }

        .brand-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 36px;
            height: 36px;
            border-radius: 12px;
            background: #14532D;
            color: #FFFFFF;
            box-shadow: 0 1px 2px rgba(28, 25, 23, 0.08);
        }

        .brand-badge svg {
            width: 20px;
            height: 20px;
            display: block;
        }

        .brand-wordmark {
            font-family: "Plus Jakarta Sans", Inter, ui-sans-serif, system-ui, sans-serif;
            font-size: 20px;
            font-weight: 700;
            letter-spacing: -0.02em;
            color: #1C1917;
        }

        .card {
            background: #FFFFFF;
            border: 1px solid #E7E5E4;
            border-radius: 16px;
            padding: 32px 28px;
            box-shadow: 0 12px 32px rgba(28, 25, 23, 0.06);
            text-align: center;
        }

        .code-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 4px 10px;
            border-radius: 999px;
            border: 1px solid #E7E5E4;
            background: #FAF9F6;
            color: #57534E;
            font-size: 11px;
            font-weight: 600;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }

        .heading {
            margin: 16px 0 0;
            font-family: "Plus Jakarta Sans", Inter, ui-sans-serif, system-ui, sans-serif;
            font-size: 24px;
            font-weight: 800;
            letter-spacing: -0.03em;
            color: #1C1917;
        }

        .helper {
            margin: 10px 0 0;
            font-size: 14px;
            line-height: 1.5;
            color: #57534E;
        }

        .actions {
            margin-top: 24px;
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            justify-content: center;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            padding: 0 18px;
            border-radius: 12px;
            border: 1px solid transparent;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: background-color 0.15s ease, border-color 0.15s ease;
        }

        .btn-primary {
            background: #14532D;
            color: #FFFFFF;
        }

        .btn-primary:hover {
            background: #166534;
        }

        .btn-secondary {
            background: #FFFFFF;
            border-color: #E7E5E4;
            color: #1C1917;
        }

        .btn-secondary:hover {
            background: #FAF9F6;
        }
    </style>
</head>
<body>
    <div class="shell">
        <div class="stack">
            <a href="/" class="brand" aria-label="Rumah home">
                <span class="brand-badge" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path
                            d="M4.5 10.5 12 4l7.5 6.5V20a1 1 0 0 1-1 1h-4.25v-5.25h-4.5V21H5.5a1 1 0 0 1-1-1v-9.5Z"
                            stroke="currentColor"
                            stroke-width="1.75"
                            stroke-linejoin="round"
                        />
                        <path
                            d="M9.25 11.75h5.5M9.25 14.25h3.25"
                            stroke="currentColor"
                            stroke-width="1.75"
                            stroke-linecap="round"
                        />
                    </svg>
                </span>
                <span class="brand-wordmark">Rumah</span>
            </a>

            <div class="card">
                <span class="code-pill">@yield('code_label')</span>
                <h1 class="heading">@yield('heading')</h1>
                <p class="helper">@yield('helper')</p>
                <div class="actions">
                    @yield('actions')
                </div>
            </div>
        </div>
    </div>
</body>
</html>
