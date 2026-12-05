@if(!empty($quickAccessEndsAt))
    @php
        $quickAccessExtensionsUsed = (int) ($quickAccessExtensionsUsed ?? 0);
        $quickAccessExtensionsMax = (int) config('crm_access.quick_grant_max_extensions', 2);
        $quickAccessMinutes = (int) config('crm_access.quick_grant_minutes', 15);
        $quickAccessCanExtend = $quickAccessExtensionsUsed < $quickAccessExtensionsMax
            && ! empty($quickAccessExtendUrl)
            && ! empty($quickAccessAdminId);
    @endphp
    <div id="crm-quick-access-timer" class="alert alert-info d-flex flex-wrap align-items-center justify-content-between mx-3 mt-3 mb-0" role="status" aria-live="polite">
        <span id="crm-quick-access-timer-text">15-minute access is on.</span>
        @if($quickAccessCanExtend)
            <button type="button" class="btn btn-sm btn-primary" id="crm-quick-access-extend" hidden>Extend {{ $quickAccessMinutes }} minutes</button>
        @endif
    </div>
    <div id="crm-quick-access-warning" class="crm-quick-access-warning" hidden>
        <div class="crm-quick-access-warning-card" role="alertdialog" aria-modal="true" aria-labelledby="crm-quick-access-warning-title" aria-describedby="crm-quick-access-warning-body">
            <h5 id="crm-quick-access-warning-title" class="mb-2">Save your work</h5>
            <p id="crm-quick-access-warning-body" class="mb-3">This 15-minute access turns off in one minute. Save your work now. After that, access to this file will be off.</p>
            <div class="d-flex flex-wrap">
                @if($quickAccessCanExtend)
                    <button type="button" class="btn btn-primary mr-2 mb-2" id="crm-quick-access-warning-extend" hidden>Extend {{ $quickAccessMinutes }} minutes</button>
                @endif
                <button type="button" class="btn btn-warning mb-2" id="crm-quick-access-warning-ok">OK, I'll save</button>
            </div>
        </div>
    </div>
    <style>
        #crm-quick-access-timer {
            position: sticky;
            top: 0;
            /* Keep below .main-topbar (1000) so global search .ts-dropdown stays above this bar.
               Keep above page content/footer (800). Do not use Bootstrap modal-backdrop (1040). */
            z-index: 900;
        }
        #crm-quick-access-timer.is-ending {
            background-color: #fff3cd;
            border-color: #ffc107;
            color: #664d03;
        }
        #crm-quick-access-timer.is-ended {
            background-color: #f8d7da;
            border-color: #f5c2c7;
            color: #842029;
        }
        .crm-quick-access-warning {
            position: fixed;
            inset: 0;
            z-index: 2000;
            display: flex;
            align-items: center;
            justify-content: center;
            background: rgba(0, 0, 0, 0.45);
            padding: 1rem;
        }
        .crm-quick-access-warning[hidden],
        #crm-quick-access-extend[hidden],
        #crm-quick-access-warning-extend[hidden] {
            display: none !important;
        }
        .crm-quick-access-warning-card {
            width: min(28rem, 100%);
            background: #fff;
            border-radius: 0.5rem;
            padding: 1.25rem 1.5rem;
            box-shadow: 0 0.5rem 1.5rem rgba(0, 0, 0, 0.2);
        }
    </style>
    <script>
        (function () {
            var endsAt = Date.parse(@json($quickAccessEndsAt));
            var serverNow = Date.parse(@json(now('UTC')->toIso8601String()));
            var extensionsUsed = @json((int) ($quickAccessExtensionsUsed ?? 0));
            var extensionsMax = @json((int) config('crm_access.quick_grant_max_extensions', 2));
            var extendUrl = @json($quickAccessExtendUrl ?? null);
            var adminId = @json(isset($quickAccessAdminId) ? (int) $quickAccessAdminId : null);
            var bar = document.getElementById('crm-quick-access-timer');
            var text = document.getElementById('crm-quick-access-timer-text');
            var dialog = document.getElementById('crm-quick-access-warning');
            var extendBtn = document.getElementById('crm-quick-access-extend');
            var warningExtendBtn = document.getElementById('crm-quick-access-warning-extend');
            if (!bar || !text || !dialog || Number.isNaN(endsAt)) {
                return;
            }
            var skew = Number.isNaN(serverNow) ? 0 : serverNow - Date.now();
            var warned = false;
            var extending = false;
            var timerId = null;

            function remainingMs() {
                return endsAt - (Date.now() + skew);
            }

            function formatClock(ms) {
                var total = Math.max(0, Math.ceil(ms / 1000));
                var minutes = Math.floor(total / 60);
                var seconds = total % 60;
                return minutes + ':' + String(seconds).padStart(2, '0');
            }

            function canExtend() {
                return !!extendUrl && !!adminId && extensionsUsed < extensionsMax;
            }

            function setExtendVisible(show) {
                var on = !!show && canExtend();
                if (extendBtn) {
                    extendBtn.hidden = !on;
                }
                if (warningExtendBtn) {
                    warningExtendBtn.hidden = !on;
                }
            }

            function scheduleTick() {
                if (timerId) {
                    window.clearTimeout(timerId);
                }
                timerId = window.setTimeout(tick, 1000);
            }

            function showWarning() {
                if (warned) {
                    return;
                }
                warned = true;
                dialog.hidden = false;
                var ok = document.getElementById('crm-quick-access-warning-ok');
                if (ok) {
                    ok.focus();
                }
            }

            function applyExtendedEnd(iso, used) {
                var next = Date.parse(iso);
                if (Number.isNaN(next)) {
                    return;
                }
                endsAt = next;
                if (typeof used === 'number') {
                    extensionsUsed = used;
                }
                warned = false;
                dialog.hidden = true;
                bar.classList.remove('is-ending', 'is-ended');
                bar.classList.add('alert-info');
                bar.setAttribute('aria-live', 'polite');
                setExtendVisible(false);
                text.textContent = '15-minute access ends in ' + formatClock(remainingMs()) + '.';
                scheduleTick();
            }

            function requestExtend() {
                if (extending || !canExtend() || remainingMs() > 60000 || remainingMs() <= 0) {
                    return;
                }
                extending = true;
                if (extendBtn) {
                    extendBtn.disabled = true;
                }
                if (warningExtendBtn) {
                    warningExtendBtn.disabled = true;
                }
                var tokenMeta = document.querySelector('meta[name="csrf-token"]');
                fetch(extendUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': tokenMeta ? tokenMeta.getAttribute('content') : '',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify({ admin_id: adminId })
                }).then(function (response) {
                    return response.json().then(function (body) {
                        return { ok: response.ok, body: body || {} };
                    });
                }).then(function (result) {
                    if (!result.ok || !result.body.ends_at) {
                        if (typeof result.body.extensions_used === 'number') {
                            extensionsUsed = result.body.extensions_used;
                        }
                        text.textContent = result.body.message || 'Could not extend access.';
                        setExtendVisible(remainingMs() <= 60000 && remainingMs() > 0);
                        return;
                    }
                    applyExtendedEnd(result.body.ends_at, result.body.extensions_used);
                }).catch(function () {
                    text.textContent = 'Could not extend access. Try again.';
                }).then(function () {
                    extending = false;
                    if (extendBtn) {
                        extendBtn.disabled = false;
                    }
                    if (warningExtendBtn) {
                        warningExtendBtn.disabled = false;
                    }
                });
            }

            if (extendBtn) {
                extendBtn.addEventListener('click', requestExtend);
            }
            if (warningExtendBtn) {
                warningExtendBtn.addEventListener('click', requestExtend);
            }
            var okButton = document.getElementById('crm-quick-access-warning-ok');
            if (okButton) {
                okButton.addEventListener('click', function () {
                    dialog.hidden = true;
                });
            }

            function tick() {
                var left = remainingMs();
                if (left <= 0) {
                    bar.classList.remove('alert-info', 'is-ending');
                    bar.classList.add('is-ended');
                    bar.setAttribute('aria-live', 'assertive');
                    text.textContent = '15-minute access is off. Save anything still open on this page. Further changes will not be kept.';
                    setExtendVisible(false);
                    dialog.hidden = true;
                    return;
                }
                if (left <= 60000) {
                    bar.classList.remove('alert-info');
                    bar.classList.add('is-ending');
                    bar.setAttribute('aria-live', 'assertive');
                    text.textContent = 'Save your work. Access turns off in ' + formatClock(left) + '.';
                    setExtendVisible(true);
                    showWarning();
                } else {
                    bar.classList.remove('is-ending', 'is-ended');
                    bar.classList.add('alert-info');
                    text.textContent = '15-minute access ends in ' + formatClock(left) + '.';
                    setExtendVisible(false);
                }
                scheduleTick();
            }

            tick();
        })();
    </script>
@endif
