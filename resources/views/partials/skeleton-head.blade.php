<style>
    .top-loading-bar,
    .staff-skeleton-layer,
    .drawer-skeleton-layer,
    .portal-skeleton-layer,
    .auth-skeleton-layer,
    .slow-net-toast {
        display: none;
    }

    /* Top progress bar is immediately visible on navigation */
    html.is-skeleton-active .top-loading-bar,
    html.is-skeleton-navigating .top-loading-bar,
    html.is-drawer-loading .top-loading-bar,
    html.is-bar-loading .top-loading-bar {
        display: block;
    }

    /* Skeletons only replace live content on genuinely slow networks, preventing flashes */
    html.is-slow-network .staff-skeleton-layer {
        display: flex;
    }

    html.is-slow-network .workspace-live-content {
        display: none !important;
    }

    html.is-slow-network[data-has-ticket="1"] .drawer-skeleton-layer {
        display: flex;
    }

    html.is-slow-network .portal-skeleton-layer {
        display: flex;
    }

    html.is-slow-network .portal-live-content {
        display: none !important;
    }

    html.is-slow-network .auth-skeleton-layer {
        display: flex;
    }

    html.is-slow-network .auth-live-content {
        display: none !important;
    }

    /* Slow connection toast is permanently disabled so it never displays */
    .slow-net-toast,
    html.is-slow-network .slow-net-toast {
        display: none !important;
    }

    @media print {
        .top-loading-bar,
        .staff-skeleton-layer,
        .drawer-skeleton-layer,
        .portal-skeleton-layer,
        .auth-skeleton-layer,
        .slow-net-toast {
            display: none !important;
        }

        .workspace-live-content,
        .portal-live-content,
        .auth-live-content {
            display: flex !important;
        }
    }
</style>
<script>
    (function () {
        var root = document.documentElement;
        var path = window.location.pathname || '/';
        var search = window.location.search || '';

        function detectVariant(p) {
            if (p === '/dashboard') {
                return 'dashboard';
            }
            if (p === '/repairs/create' || p === '/settings' || p === '/backups') {
                return 'form';
            }
            if ((p.indexOf('/repairs/') === 0 && p !== '/repairs/create') || p.indexOf('/invoices/') === 0) {
                return 'detail';
            }
            if (p.indexOf('/track') === 0) {
                return 'portal';
            }
            var staffResetPrefix = {{ \Illuminate\Support\Js::from('/'.(trim((string) config('auth.staff_login_path', 'staff-portal'), '/') ?: 'staff-portal').'/reset-password/') }};
            if (p === {{ \Illuminate\Support\Js::from(route('login', [], false)) }} || p === {{ \Illuminate\Support\Js::from(route('password.request', [], false)) }} || p.indexOf(staffResetPrefix) === 0) {
                return 'auth';
            }
            return 'table';
        }

        root.setAttribute('data-skeleton-variant', detectVariant(path));
        if (search.indexOf('ticket=') !== -1) {
            root.setAttribute('data-has-ticket', '1');
        }

        var conn = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
        var isSlowConn = Boolean(conn && (conn.saveData || /^(slow-2g|2g|3g)$/.test(conn.effectiveType || '')));

        if (document.readyState === 'loading') {
            root.classList.add('is-skeleton-active');
        }

        var slowBootTimer = null;

        function finishBootSkeleton() {
            clearTimeout(slowBootTimer);
            root.classList.remove(
                'is-skeleton-active',
                'is-skeleton-navigating',
                'is-drawer-loading',
                'is-bar-loading',
                'is-slow-network'
            );
            root.removeAttribute('data-has-ticket');
        }

        if (document.readyState === 'interactive' || document.readyState === 'complete') {
            requestAnimationFrame(finishBootSkeleton);
        } else {
            document.addEventListener('DOMContentLoaded', function () {
                if (isSlowConn) {
                    setTimeout(finishBootSkeleton, 160);
                } else {
                    requestAnimationFrame(finishBootSkeleton);
                }
            }, { once: true });
        }

        window.addEventListener('pageshow', finishBootSkeleton);
        setTimeout(finishBootSkeleton, 2200);
    })();
</script>
