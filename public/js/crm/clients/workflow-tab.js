/**
 * Workflow Tab - partial refresh after status changes (no full page reload)
 */
(function() {
    'use strict';

    var initialized = false;

    function csrfToken() {
        return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    }

    function workflowUrls() {
        var urls = (window.ClientDetailConfig && window.ClientDetailConfig.urls) || {};
        return {
            updateNextStage: urls.updateNextStage,
            updatePreviousStage: urls.updatePreviousStage,
            updateDeadline: urls.updateDeadline,
            changeWorkflow: urls.changeWorkflow,
            discontinue: urls.discontinue,
            reopen: urls.reopen,
            completeWorkflowChecklist: urls.completeWorkflowChecklist,
            saveWorkflowFileNote: urls.saveWorkflowFileNote,
            eoiWorkflowFields: urls.eoiWorkflowFields,
            eoiWorkflowTask: urls.eoiWorkflowTask,
            eoiWorkflowTaskToggle: urls.eoiWorkflowTaskToggle,
            eoiWorkflowTaskRemove: urls.eoiWorkflowTaskRemove,
            eoiWorkflowReopenStage: urls.eoiWorkflowReopenStage,
            visaWorkflowFields: urls.visaWorkflowFields,
            visaWorkflowTask: urls.visaWorkflowTask,
            visaWorkflowTaskToggle: urls.visaWorkflowTaskToggle,
            visaWorkflowTaskRemove: urls.visaWorkflowTaskRemove,
            visaWorkflowRequest: urls.visaWorkflowRequest,
            visaWorkflowRequestUpdate: urls.visaWorkflowRequestUpdate,
            visaWorkflowRequestComplete: urls.visaWorkflowRequestComplete,
            visaWorkflowRequestDismiss: urls.visaWorkflowRequestDismiss,
            visaWorkflowReopenStage: urls.visaWorkflowReopenStage
        };
    }

    /** Extra modals are lazy stubs until ensureClientDetailModal loads real HTML (see lazy-modals.js). */
    function ensureWorkflowClientDetailModal(modalId) {
        if (typeof window.ensureClientDetailModal === 'function') {
            return window.ensureClientDetailModal(modalId);
        }

        return Promise.resolve();
    }

    function workflowModalLoadErrorMessage(err) {
        return (err && err.message) ? err.message : 'Could not load the dialog. Please refresh the page.';
    }

    function openDecisionReceivedModal(matterId) {
        var matterEl = document.getElementById('decision-received-matter-id');
        var outcomeEl = document.getElementById('decision-outcome');
        var noteEl = document.getElementById('decision-note');
        if (!matterEl || !outcomeEl || !noteEl) {
            alert('Decision Received form is not available. Please refresh the page.');
            return;
        }

        matterEl.value = matterId;
        outcomeEl.value = '';
        noteEl.value = '';
        var outcomeErr = document.querySelector('.decision-outcome-error strong');
        var noteErr = document.querySelector('.decision-note-error strong');
        if (outcomeErr) {
            outcomeErr.textContent = '';
        }
        if (noteErr) {
            noteErr.textContent = '';
        }
        $('#decision-received-modal').modal('show');
    }

    function getActiveTabId() {
        return document.querySelector('.client-nav-button.active')?.getAttribute('data-tab') || '';
    }

    function ensureStageNavBackButtonVisible() {
        ['back-to-previous-stage', 'workflow-tab-back-to-previous-stage'].forEach(function(btnId) {
            var btn = document.getElementById(btnId);
            if (!btn) return;

            // Workflow v2 header/toolbar use scoped icon styles — do not force portal button layout
            if (btn.closest('.workflow-v2-toolbar') || btn.closest('.workflow-v2-header')) {
                return;
            }

            btn.style.setProperty('display', 'inline-block', 'important');
            btn.style.setProperty('visibility', 'visible', 'important');
            btn.style.setProperty('opacity', '1', 'important');
            btn.style.setProperty('color', '#3490dc', 'important');
            btn.style.setProperty('border-color', '#3490dc', 'important');
            btn.style.setProperty('background-color', '#ffffff', 'important');
        });
    }

    function refreshActivityFeedIfVisible() {
        try {
            if (typeof $ === 'undefined' || !$('#activity-feed').length) {
                return;
            }
            if (!$('#activity-feed').is(':visible')) {
                return;
            }
            if (typeof window.loadActivities === 'function') {
                window.loadActivities();
            }
            if (typeof getallactivities === 'function') {
                getallactivities();
            }
        } catch (err) {
            console.warn('[WorkflowTab] Activity feed refresh skipped', err);
        }
    }

    function refreshWorkflowV2Icons(root) {
        if (typeof refreshLucideIcons !== 'function') {
            return;
        }
        var target = root || document.getElementById('workflow-tab') || document.getElementById('client_portal-tab');
        if (target) {
            refreshLucideIcons(target);
        }
    }

    var workflowTabLoadPromise = null;
    var clientPortalTabLoadPromise = null;

    function workflowTabFragmentUrl(tabEl) {
        var el = tabEl || document.getElementById('workflow-tab');
        if (el && el.getAttribute('data-workflow-url')) {
            return el.getAttribute('data-workflow-url');
        }
        var urls = (window.ClientDetailConfig && window.ClientDetailConfig.urls) || {};
        if (urls.workflowTab) {
            return urls.workflowTab;
        }
        var encodeId = window.ClientDetailConfig && window.ClientDetailConfig.encodeId;
        if (!encodeId) {
            return '';
        }
        var matterRef = (window.ClientDetailConfig.matterId || window.ClientDetailConfig.matterRefNo || '');
        var url = '/clients/detail-workflow-tab/' + encodeURIComponent(encodeId);
        if (matterRef) {
            url += '/' + encodeURIComponent(matterRef);
        }
        return url;
    }

    function clientPortalTabFragmentUrl(tabEl) {
        var el = tabEl || document.getElementById('client_portal-tab');
        if (el && el.getAttribute('data-portal-url')) {
            return el.getAttribute('data-portal-url');
        }
        var urls = (window.ClientDetailConfig && window.ClientDetailConfig.urls) || {};
        if (urls.clientPortalTab) {
            return urls.clientPortalTab;
        }
        // Build from known client/matter config when the attribute was lost after an HTML replace.
        var encodeId = window.ClientDetailConfig && window.ClientDetailConfig.encodeId;
        if (!encodeId) {
            return '';
        }
        var matterRef = (window.ClientDetailConfig.matterId || window.ClientDetailConfig.matterRefNo || '');
        var url = '/clients/detail-client-portal-tab/' + encodeURIComponent(encodeId);
        if (matterRef) {
            url += '/' + encodeURIComponent(matterRef);
        }
        return url;
    }

    function importTabFragment(node) {
        if (!node) {
            return null;
        }
        try {
            return document.importNode(node, true);
        } catch (err) {
            return node;
        }
    }

    function clientPortalStylesheetHref(root, parsedDoc) {
        var fromRoot = root && root.querySelector
            ? root.querySelector('link[data-client-portal-css]')
            : null;
        if (fromRoot && fromRoot.getAttribute('href')) {
            return fromRoot.getAttribute('href');
        }
        var fromParsed = parsedDoc && parsedDoc.querySelector
            ? parsedDoc.querySelector('link[data-client-portal-css]')
            : null;
        if (fromParsed && fromParsed.getAttribute('href')) {
            return fromParsed.getAttribute('href');
        }
        var urls = (window.ClientDetailConfig && window.ClientDetailConfig.urls) || {};
        return urls.clientPortalCss || '';
    }

    /**
     * Portal tab CSS lives in a file (not a sibling <style> after #client_portal-tab).
     * Recreate the <link> in document.head because DOMParser + importNode often
     * does not apply stylesheets from the parsed fragment.
     */
    function ensureClientPortalStylesheet(root, parsedDoc) {
        if (document.head.querySelector('link[data-client-portal-css][href]')) {
            return;
        }
        var href = clientPortalStylesheetHref(root, parsedDoc);
        if (!href) {
            return;
        }
        var link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = href;
        link.setAttribute('data-client-portal-css', '1');
        document.head.appendChild(link);
    }

    /**
     * Portal scripts/modals live outside #client_portal-tab in the fragment.
     * Import them once so lazy open matches a full reload (messages, documents, move-doc).
     */
    function importClientPortalOrphanAssets(doc, afterEl) {
        if (!doc || !doc.body || !afterEl || !afterEl.parentNode) {
            return;
        }

        ensureClientPortalStylesheet(afterEl, doc);

        var insertAfter = afterEl;
        var scriptHosts = [];

        Array.prototype.forEach.call(doc.body.children, function(child) {
            if (child.id === 'client_portal-tab') {
                return;
            }
            if (String(child.tagName).toLowerCase() === 'style') {
                return;
            }
            if (String(child.tagName).toLowerCase() === 'link') {
                return;
            }

            var imported = importTabFragment(child);
            if (!imported) {
                return;
            }

            if (imported.id) {
                var existing = document.getElementById(imported.id);
                if (existing && existing !== afterEl) {
                    existing.replaceWith(imported);
                    insertAfter = imported;
                    scriptHosts.push(imported);
                    return;
                }
            }

            insertAfter.parentNode.insertBefore(imported, insertAfter.nextSibling);
            insertAfter = imported;
            scriptHosts.push(imported);
        });

        if (window.__clientPortalOrphanScriptsLoaded) {
            return;
        }

        scriptHosts.forEach(function(host) {
            activateInjectedScripts(host);
        });
        window.__clientPortalOrphanScriptsLoaded = true;
    }

    function showWorkflowLazyError(message) {
        var tab = document.getElementById('workflow-tab');
        if (!tab) {
            return;
        }
        var placeholder = tab.querySelector('[data-workflow-lazy-placeholder]');
        if (placeholder) {
            placeholder.textContent = message || 'Failed to load workflow. Please refresh the page.';
            return;
        }
        var container = tab.querySelector('.workflow-tab-container') || tab;
        container.innerHTML = '<div class="workflow-v2-empty" data-workflow-lazy-placeholder>' +
            (message || 'Failed to load workflow. Please refresh the page.') +
            '</div>';
    }

    /**
     * Load Workflow tab HTML from the dedicated fragment endpoint when marked lazy
     * (or when force=true for post-action refresh). Client Portal is unchanged.
     */
    function ensureWorkflowTabLoaded(force) {
        var currentTab = document.getElementById('workflow-tab');
        if (!currentTab) {
            return Promise.resolve(null);
        }

        var needsLoad = force === true
            || currentTab.getAttribute('data-workflow-lazy') === '1'
            || !!currentTab.querySelector('[data-workflow-lazy-placeholder]');

        if (!needsLoad) {
            return Promise.resolve(currentTab);
        }

        if (workflowTabLoadPromise) {
            return workflowTabLoadPromise;
        }

        var url = workflowTabFragmentUrl(currentTab);
        if (!url) {
            showWorkflowLazyError('Workflow URL is missing. Please refresh the page.');
            return Promise.reject(new Error('Workflow fragment URL missing'));
        }

        currentTab.setAttribute('data-workflow-loading', '1');
        var wasActive = currentTab.classList.contains('active');

        workflowTabLoadPromise = fetch(url, {
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'text/html'
            },
            credentials: 'same-origin'
        })
        .then(function(response) {
            if (!response.ok) {
                throw new Error('Failed to load workflow tab fragment (' + response.status + ')');
            }
            return response.text();
        })
        .then(function(html) {
            currentTab = document.getElementById('workflow-tab');
            if (!currentTab || !currentTab.parentNode) {
                throw new Error('Workflow tab element no longer in document');
            }
            var doc = new DOMParser().parseFromString(html, 'text/html');
            var parsedTab = doc.querySelector('#workflow-tab');
            if (!parsedTab) {
                throw new Error('Workflow tab fragment not found in response');
            }
            var newTab = importTabFragment(parsedTab);
            if (!newTab) {
                throw new Error('Failed to import workflow tab fragment');
            }
            newTab.removeAttribute('data-workflow-lazy');
            newTab.removeAttribute('data-workflow-loading');
            if (!newTab.getAttribute('data-workflow-url') && url) {
                newTab.setAttribute('data-workflow-url', url);
            }
            if (wasActive || currentTab.classList.contains('active')) {
                newTab.classList.add('active');
            }
            currentTab.replaceWith(newTab);
            refreshWorkflowV2Icons(newTab);
            ensureStageNavBackButtonVisible();
            initWorkflowV2StageNavigation();
            return newTab;
        })
        .catch(function(err) {
            var tab = document.getElementById('workflow-tab');
            if (tab) {
                tab.removeAttribute('data-workflow-loading');
            }
            showWorkflowLazyError('Failed to load workflow. Please refresh the page.');
            throw err;
        })
        .finally(function() {
            workflowTabLoadPromise = null;
        });

        return workflowTabLoadPromise;
    }

    function bootWorkflowTabIfNeeded() {
        var tab = document.getElementById('workflow-tab');
        if (!tab) {
            return;
        }
        var needsLoad = tab.getAttribute('data-workflow-lazy') === '1'
            || !!tab.querySelector('[data-workflow-lazy-placeholder]');
        if (!needsLoad) {
            return;
        }
        var activeNav = document.querySelector('.client-nav-button.active');
        var activeTab = (activeNav && activeNav.getAttribute('data-tab'))
            || (window.ClientDetailConfig && window.ClientDetailConfig.activeTab)
            || '';
        var path = window.location.pathname || '';
        if (activeTab === 'workflow' || /\/workflow\/?$/.test(path)) {
            ensureWorkflowTabLoaded().catch(function(err) {
                console.error('[WorkflowTab] Boot load failed', err);
            });
        }
    }

    /**
     * Re-run inline scripts from an AJAX-injected tab fragment.
     * DOMContentLoaded already fired on the host page, so those listeners are invoked immediately.
     */
    function activateInjectedScripts(root) {
        if (!root) {
            return;
        }
        var scripts = [];
        if (root.tagName && String(root.tagName).toLowerCase() === 'script') {
            scripts = [root];
        } else if (root.querySelectorAll) {
            scripts = Array.prototype.slice.call(root.querySelectorAll('script'));
        }
        scripts.forEach(function(oldScript) {
            var scriptType = (oldScript.getAttribute('type') || '').toLowerCase();
            if (scriptType && scriptType !== 'text/javascript' && scriptType !== 'application/javascript') {
                return;
            }
            var s = document.createElement('script');
            Array.prototype.slice.call(oldScript.attributes || []).forEach(function(attr) {
                if (attr.name === 'src' || attr.name === 'type') {
                    return;
                }
                s.setAttribute(attr.name, attr.value);
            });
            if (oldScript.src) {
                s.src = oldScript.src;
                s.async = false;
            } else {
                var code = oldScript.textContent || '';
                if (document.readyState !== 'loading') {
                    code = '(function(){\n' +
                        'var __docAdd = Document.prototype.addEventListener;\n' +
                        'Document.prototype.addEventListener = function(type, listener, options){\n' +
                        '  if (String(type).toLowerCase() === "domcontentloaded") {\n' +
                        '    try { listener.call(this); } catch (e) { console.error(e); }\n' +
                        '    return;\n' +
                        '  }\n' +
                        '  return __docAdd.call(this, type, listener, options);\n' +
                        '};\n' +
                        'try {\n' + code + '\n} finally {\n' +
                        '  Document.prototype.addEventListener = __docAdd;\n' +
                        '}\n' +
                        '})();';
                }
                s.textContent = code;
            }
            oldScript.parentNode.replaceChild(s, oldScript);
        });
    }

    /**
     * Load Client Portal tab HTML from the dedicated fragment endpoint when marked lazy
     * (or when force=true for post-action refresh). Does not change Workflow tab.
     */
    function ensureClientPortalTabLoaded(force) {
        var currentTab = document.getElementById('client_portal-tab');
        if (!currentTab) {
            return Promise.resolve(null);
        }

        var needsLoad = force === true
            || currentTab.getAttribute('data-portal-lazy') === '1'
            || !!currentTab.querySelector('[data-portal-lazy-placeholder]');

        if (!needsLoad) {
            return Promise.resolve(currentTab);
        }

        if (clientPortalTabLoadPromise) {
            return clientPortalTabLoadPromise;
        }

        var url = clientPortalTabFragmentUrl(currentTab);
        if (!url) {
            return Promise.resolve(currentTab);
        }

        ensureClientPortalStylesheet(currentTab);
        currentTab.setAttribute('data-portal-loading', '1');
        var wasActive = currentTab.classList.contains('active');

        clientPortalTabLoadPromise = fetch(url, {
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'text/html'
            },
            credentials: 'same-origin'
        })
        .then(function(response) {
            if (!response.ok) {
                throw new Error('Failed to load client portal tab fragment');
            }
            return response.text();
        })
        .then(function(html) {
            currentTab = document.getElementById('client_portal-tab');
            if (!currentTab || !currentTab.parentNode) {
                throw new Error('Client portal tab element no longer in document');
            }
            var doc = new DOMParser().parseFromString(html, 'text/html');
            var parsedTab = doc.querySelector('#client_portal-tab');
            if (!parsedTab) {
                throw new Error('Client portal tab fragment not found');
            }
            var newTab = importTabFragment(parsedTab);
            if (!newTab) {
                throw new Error('Failed to import client portal tab fragment');
            }
            newTab.removeAttribute('data-portal-lazy');
            newTab.removeAttribute('data-portal-loading');
            if (!newTab.getAttribute('data-portal-url') && url) {
                newTab.setAttribute('data-portal-url', url);
            }
            if (wasActive || currentTab.classList.contains('active')) {
                newTab.classList.add('active');
            }
            currentTab.replaceWith(newTab);
            ensureClientPortalStylesheet(newTab, doc);
            activateInjectedScripts(newTab);
            importClientPortalOrphanAssets(doc, newTab);
            refreshWorkflowV2Icons(newTab);
            ensureStageNavBackButtonVisible();
            bindClientPortalSubTabDelegation();
            initWorkflowV2StageNavigation();
            return newTab;
        })
        .catch(function(err) {
            var tab = document.getElementById('client_portal-tab');
            if (tab) {
                tab.removeAttribute('data-portal-loading');
            }
            throw err;
        })
        .finally(function() {
            clientPortalTabLoadPromise = null;
        });

        return clientPortalTabLoadPromise;
    }

    function refreshTabPane(tabSelector) {
        var currentTab = document.querySelector(tabSelector);
        if (!currentTab) {
            return Promise.resolve();
        }

        // Workflow tab: use dedicated fragment (avoids re-rendering the full client detail page).
        if (tabSelector === '#workflow-tab' && workflowTabFragmentUrl(currentTab)) {
            return ensureWorkflowTabLoaded(true);
        }

        // Client Portal tab: use dedicated fragment (avoids pulling a lazy shell from another tab URL).
        if (tabSelector === '#client_portal-tab') {
            return ensureClientPortalTabLoaded(true);
        }

        var wasActive = currentTab.classList.contains('active');

        return fetch(window.location.href, {
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'text/html'
            },
            credentials: 'same-origin'
        })
        .then(function(response) {
            if (!response.ok) {
                throw new Error('Failed to refresh tab: ' + tabSelector);
            }
            return response.text();
        })
        .then(function(html) {
            var doc = new DOMParser().parseFromString(html, 'text/html');
            var newTab = doc.querySelector(tabSelector);
            if (!newTab) {
                throw new Error('Tab fragment not found: ' + tabSelector);
            }
            if (!currentTab.parentNode) {
                throw new Error('Tab element no longer in document: ' + tabSelector);
            }
            if (wasActive) {
                newTab.classList.add('active');
            }
            currentTab.replaceWith(newTab);
            refreshWorkflowV2Icons(newTab);
        });
    }

    function refreshSidebarMatterStatus() {
        return fetch(window.location.href, {
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'text/html'
            },
            credentials: 'same-origin'
        })
        .then(function(response) {
            if (!response.ok) {
                return;
            }
            return response.text();
        })
        .then(function(html) {
            if (!html) {
                return;
            }
            var doc = new DOMParser().parseFromString(html, 'text/html');
            var newBadge = doc.querySelector('.matter-status-badge');
            var currentBadge = document.querySelector('.matter-status-badge');
            if (newBadge && currentBadge) {
                currentBadge.innerHTML = newBadge.innerHTML;
            }
        })
        .catch(function(err) {
            console.warn('[WorkflowTab] Sidebar status refresh skipped', err);
        });
    }

    function bindClientPortalSubTabDelegation() {
        if (bindClientPortalSubTabDelegation.initialized) {
            return;
        }
        bindClientPortalSubTabDelegation.initialized = true;

        document.addEventListener('click', function(e) {
            var tabLink = e.target.closest('.client-portal-tab-link');
            if (!tabLink) {
                return;
            }

            var portalTab = document.getElementById('client_portal-tab');
            if (!portalTab || !portalTab.contains(tabLink)) {
                return;
            }

            e.preventDefault();

            var tabItem = tabLink.closest('.client-portal-tab-item');
            if (!tabItem) {
                return;
            }

            var targetTab = tabItem.getAttribute('data-tab');
            portalTab.querySelectorAll('.client-portal-tab-item').forEach(function(item) {
                item.classList.remove('active');
            });
            portalTab.querySelectorAll('.client-portal-tab-pane').forEach(function(pane) {
                pane.classList.remove('active');
            });
            tabItem.classList.add('active');

            var targetPane = document.getElementById(targetTab + '-tab');
            if (targetPane) {
                targetPane.classList.add('active');
            }
            if (targetTab === 'activities') {
                if (typeof refreshWorkflowV2Icons === 'function') {
                    refreshWorkflowV2Icons(targetPane);
                }
                initWorkflowV2Root(document.getElementById('client_portal-tab'));
            }
        });
    }

    function refreshClientPortalTab() {
        return ensureClientPortalTabLoaded(true).then(function() {
            ensureStageNavBackButtonVisible();
            bindClientPortalSubTabDelegation();
            initWorkflowV2StageNavigation();
            return refreshSidebarMatterStatus();
        }).then(function() {
            refreshActivityFeedIfVisible();
        });
    }

    function escapeHtml(text) {
        var div = document.createElement('div');
        div.textContent = text == null ? '' : String(text);
        return div.innerHTML;
    }

    function parseWorkflowV2StagesData(root) {
        var scope = root || document.getElementById('workflow-tab') || document;
        var scriptEl = scope.querySelector
            ? scope.querySelector('#workflow-v2-stages-data')
            : document.getElementById('workflow-v2-stages-data');
        if (!scriptEl || !scriptEl.textContent) {
            return null;
        }
        try {
            return JSON.parse(scriptEl.textContent);
        } catch (err) {
            console.error('[WorkflowTab] Failed to parse workflow stage data', err);
            return null;
        }
    }

    function getWorkflowTabAdvanceButton() {
        var workflowTab = document.getElementById('workflow-tab');
        if (workflowTab) {
            return workflowTab.querySelector('.js-workflow-advance-btn.workflow-v2-advance-btn')
                || workflowTab.querySelector('#workflow-tab-proceed-to-next-stage')
                || workflowTab.querySelector('.js-workflow-advance-btn');
        }
        return document.getElementById('workflow-tab-proceed-to-next-stage')
            || document.getElementById('proceed-to-next-stage');
    }

    function getWorkflowInteractiveRoot(fromEl) {
        if (fromEl && fromEl.closest) {
            var inPortal = fromEl.closest('#client_portal-tab');
            if (inPortal && isWorkflowChecklistInteractive(inPortal)) {
                return inPortal;
            }
            var inWorkflow = fromEl.closest('#workflow-tab');
            if (inWorkflow && isWorkflowChecklistInteractive(inWorkflow)) {
                return inWorkflow;
            }
        }

        var activeTab = getActiveTabId();
        if (activeTab === 'client_portal') {
            var portal = document.getElementById('client_portal-tab');
            if (portal && isWorkflowChecklistInteractive(portal)) {
                return portal;
            }
        }

        var workflowTab = document.getElementById('workflow-tab');
        if (workflowTab && isWorkflowChecklistInteractive(workflowTab)) {
            return workflowTab;
        }

        var portalTab = document.getElementById('client_portal-tab');
        if (portalTab && isWorkflowChecklistInteractive(portalTab)) {
            return portalTab;
        }

        return workflowTab || portalTab || document;
    }

    function getWorkflowAdvanceButtons(root) {
        var scope = root || getWorkflowInteractiveRoot() || document;
        var buttons = [];
        var seen = {};

        function pushBtn(btn) {
            if (!btn || seen[btn.id || buttons.length]) {
                if (btn && !btn.id && buttons.indexOf(btn) === -1) {
                    buttons.push(btn);
                }
                return;
            }
            if (btn.id) {
                seen[btn.id] = true;
            }
            if (buttons.indexOf(btn) === -1) {
                buttons.push(btn);
            }
        }

        if (scope.querySelectorAll) {
            scope.querySelectorAll(
                '.js-workflow-advance-btn, #workflow-tab-proceed-to-next-stage, #workflow-tab-proceed-to-next-stage-header, #client-portal-activities-proceed-to-next-stage, #proceed-to-next-stage'
            ).forEach(pushBtn);
        }

        // Client Portal page-header advance lives in the same tab root
        if (scope.id === 'client_portal-tab' || (scope.closest && scope.closest('#client_portal-tab'))) {
            pushBtn(document.getElementById('proceed-to-next-stage'));
        }

        if (!buttons.length) {
            pushBtn(getWorkflowTabAdvanceButton());
        }
        return buttons;
    }

    function setWorkflowAdvanceButtonVisible(btn, isCurrentStage) {
        if (!btn) {
            return;
        }
        // Page-header portal advance stays visible; header icon advance stays visible too.
        // Only the panel footer "Advance…" button follows whether the viewed stage is current.
        if (btn.id === 'proceed-to-next-stage') {
            return;
        }
        if (btn.closest && btn.closest('.workflow-v2-header')) {
            return;
        }
        if (btn.id && String(btn.id).indexOf('-header') !== -1) {
            return;
        }
        var advanceDisplay = btn.classList.contains('workflow-v2-advance-btn') ? '' : 'inline-flex';
        btn.style.display = isCurrentStage ? advanceDisplay : 'none';
    }

    function setWorkflowAdvanceButtonState(btn, isCurrentStage, outstandingRequired, isLastStage) {
        var scope = (btn && btn.closest)
            ? (btn.closest('#workflow-tab') || btn.closest('#client_portal-tab') || getWorkflowInteractiveRoot(btn))
            : getWorkflowInteractiveRoot();
        var buttons = getWorkflowAdvanceButtons(scope);
        if (!buttons.length && btn) {
            buttons = [btn];
        }

        var blocked = !!isLastStage || ((parseInt(outstandingRequired, 10) || 0) > 0);
        buttons.forEach(function(advanceBtn) {
            setWorkflowAdvanceButtonVisible(advanceBtn, isCurrentStage);
            advanceBtn.disabled = blocked;
            if (blocked && (parseInt(outstandingRequired, 10) || 0) > 0) {
                advanceBtn.setAttribute('title', 'Complete all required checklist items to advance');
                advanceBtn.setAttribute('data-tooltip', 'Complete all required checklist items to advance');
            } else if (!isLastStage) {
                advanceBtn.setAttribute('title', 'Proceed to Next Stage');
                advanceBtn.setAttribute('data-tooltip', 'Proceed to Next Stage');
            }
        });
    }

    function isWorkflowChecklistInteractive(root) {
        var scope = root || getWorkflowInteractiveRoot() || document;
        var body = scope.querySelector
            ? scope.querySelector('#workflow-v2-body')
            : document.getElementById('workflow-v2-body');
        return !!(body && body.getAttribute('data-checklist-interactive') === '1');
    }

    function getWorkflowMatterId(root) {
        var scope = root || getWorkflowInteractiveRoot() || document;
        var body = scope.querySelector
            ? scope.querySelector('#workflow-v2-body')
            : document.getElementById('workflow-v2-body');
        return body ? (body.getAttribute('data-matter-id') || '') : '';
    }

    function isEoiWorkflowLayout(root) {
        var scope = root || getWorkflowInteractiveRoot() || document;
        var body = scope.querySelector
            ? scope.querySelector('#workflow-v2-body')
            : document.getElementById('workflow-v2-body');
        return !!(body && body.getAttribute('data-eoi-layout') === '1');
    }

    function isVisaWorkflowLayout(root) {
        var scope = root || getWorkflowInteractiveRoot() || document;
        var body = scope.querySelector
            ? scope.querySelector('#workflow-v2-body')
            : document.getElementById('workflow-v2-body');
        return !!(body && body.getAttribute('data-visa-layout') === '1');
    }

    function isHtmlWorkflowLayout(root) {
        return isEoiWorkflowLayout(root) || isVisaWorkflowLayout(root);
    }

    function renderWorkflowV2Checklist(rows, options) {
        options = options || {};
        var interactive = !!options.interactive;
        var readOnly = options.readOnly !== false && !interactive;
        var eoiLayout = !!options.eoiLayout;

        if (!rows || rows.length === 0) {
            return '<div class="workflow-v2-checklist-empty" id="workflow-v2-checklist-empty">'
                + 'No checklist items for this stage. '
                + 'Add items from Client Portal &rarr; Documents, or configure templates in Admin Console.'
                + '</div>';
        }

        // All incomplete items are open when the stage is interactive (any order).
        var html = '<div class="workflow-v2-checklist" id="workflow-v2-checklist">';
        rows.forEach(function(item, index) {
            var done = !!item.done;
            var required = !!item.required;
            var itemId = item.id != null ? item.id : '';
            var isActive = interactive && !readOnly && !done && !!itemId;
            var disabled = !isActive;
            var origin = item.origin ? String(item.origin) : '';
            var originLabel = item.origin_label ? String(item.origin_label) : '';
            var itemClass = 'workflow-v2-checklist-item'
                + (done ? ' is-done' : '')
                + (disabled && !done && !originLabel ? ' is-locked-item' : '');
            html += '<div class="' + itemClass + '"'
                + ' data-checklist-id="' + escapeHtml(itemId) + '"'
                + ' data-checklist-index="' + index + '"'
                + ' data-required="' + (required ? '1' : '0') + '"'
                + (origin ? ' data-origin="' + escapeHtml(origin) + '"' : '') + '>'
                + '<input type="checkbox" class="workflow-v2-checklist-checkbox"'
                + (done ? ' checked' : '')
                + (disabled ? ' disabled' : '')
                + ' data-checklist-id="' + escapeHtml(itemId) + '"'
                + ' aria-label="' + escapeHtml(item.label) + '">'
                + '<span class="workflow-v2-checklist-label">' + escapeHtml(item.label) + '</span>';
            if (originLabel) {
                html += '<span class="workflow-v2-origin-badge is-' + escapeHtml(origin) + '">'
                    + escapeHtml(originLabel) + '</span>';
            }
            if (required && !eoiLayout) {
                html += '<span class="workflow-v2-required-badge">Required</span>';
            }
            html += '</div>';
        });
        html += '</div>';
        return html;
    }

    function updateWorkflowV2Outstanding(outstanding, root) {
        var scope = root || document.getElementById('workflow-tab') || document;
        var wrap = scope.querySelector
            ? scope.querySelector('#workflow-v2-footer-outstanding')
            : document.getElementById('workflow-v2-footer-outstanding');
        var textEl = scope.querySelector
            ? scope.querySelector('#workflow-v2-outstanding-text')
            : document.getElementById('workflow-v2-outstanding-text');
        if (!wrap || !textEl) {
            return;
        }

        var count = parseInt(outstanding, 10) || 0;
        wrap.classList.toggle('is-clear', count === 0);
        if (isEoiWorkflowLayout(scope)) {
            textEl.textContent = count > 0 ? 'Complete all checks and fields' : 'Ready to continue';
            return;
        }
        textEl.textContent = count > 0
            ? (count + ' Required item' + (count === 1 ? '' : 's') + ' outstanding')
            : 'All required items complete';
    }

    function applyWorkflowV2PortalMapping(scope, stage) {
        var block = scope.querySelector
            ? scope.querySelector('#workflow-v2-portal-mapping')
            : document.getElementById('workflow-v2-portal-mapping');
        if (!block) {
            return;
        }

        var mapping = stage && stage.portalMapping ? stage.portalMapping : null;
        if (!mapping) {
            block.style.display = 'none';
            return;
        }

        block.style.display = '';

        var crmEl = block.querySelector('[data-portal-map="crm"]');
        if (crmEl) {
            crmEl.textContent = 'CRM ' + (stage.index || '');
        }

        var cliEl = block.querySelector('[data-portal-map="cli"]');
        if (cliEl) {
            cliEl.textContent = mapping.client_label || '';
        }

        var chip = block.querySelector('[data-portal-map="chip"]');
        if (chip) {
            chip.textContent = mapping.tag_label || '';
            chip.className = 'workflow-v2-portal-map-chip is-' + (mapping.tag || 'bansal');
        }

        var silentEl = block.querySelector('[data-portal-map="silent"]');
        if (silentEl) {
            if (mapping.silent) {
                silentEl.removeAttribute('hidden');
            } else {
                silentEl.setAttribute('hidden', 'hidden');
            }
        }

        var pctEl = block.querySelector('[data-portal-map="pct"]');
        if (pctEl) {
            pctEl.textContent = String(mapping.pct != null ? mapping.pct : 0) + '%';
        }

        var notif = block.querySelector('[data-portal-map="notif"]');
        if (notif) {
            notif.innerHTML = '';
            if (mapping.silent || !mapping.notif_title) {
                notif.classList.add('is-none');
                notif.textContent = 'No notification — silent stage. The client app updates progress quietly or not at all.';
            } else {
                notif.classList.remove('is-none');
                var titleEl = document.createElement('b');
                titleEl.textContent = mapping.notif_title;
                notif.appendChild(titleEl);
                notif.appendChild(document.createTextNode(mapping.notif_body || ''));
            }
        }

        var tasksEl = block.querySelector('[data-portal-map="tasks"]');
        if (tasksEl) {
            tasksEl.innerHTML = '';
            var tasks = mapping.tasks || [];
            if (!tasks.length) {
                var empty = document.createElement('span');
                empty.className = 'workflow-v2-portal-map-tasks-empty';
                empty.textContent = 'None — nothing is required from the client at this stage.';
                tasksEl.appendChild(empty);
            } else {
                tasks.forEach(function(task) {
                    var pill = document.createElement('span');
                    pill.className = 'workflow-v2-portal-task-pill is-' + (task.task_type || 'upload');
                    pill.textContent = task.name || '';
                    tasksEl.appendChild(pill);
                });
            }
        }

        var appNote = block.querySelector('[data-portal-map="app-note"]');
        if (appNote) {
            appNote.textContent = mapping.app_note || '';
        }

        var rule = block.querySelector('[data-portal-map="rule"]');
        if (rule) {
            rule.textContent = mapping.rule || '';
        }
    }

    function eoiPanelData(data) {
        return (data && data.eoiPanel) ? data.eoiPanel : null;
    }

    function eoiFieldsForStage(data, stage) {
        var panel = eoiPanelData(data);
        if (!panel || !stage || !panel.fields_by_stage) {
            return [];
        }
        return panel.fields_by_stage[stage.name] || [];
    }

    function countEoiMissingFields(scope, stage, data) {
        var fields = eoiFieldsForStage(data, stage);
        var missing = 0;
        fields.forEach(function(field) {
            if (field.kind === 'notice') {
                missing += 1;
                return;
            }
            if (String(field.value || '').trim() === '') {
                missing += 1;
            }
        });
        return missing;
    }

    function renderEoiWorkflowFields(scope, stage, data, isCurrentStage) {
        var wrap = scope.querySelector('#workflow-v2-eoi-fields');
        if (!wrap) {
            return;
        }
        var fields = eoiFieldsForStage(data, stage);
        var notices = fields.filter(function(field) { return field.kind === 'notice'; });
        var inputs = fields.filter(function(field) { return field.kind === 'field'; });
        var html = '';
        if (notices.length) {
            html += '<p class="workflow-v2-eoi-warn">';
            notices.forEach(function(notice) {
                html += escapeHtml(notice.text || '') + '<br>';
            });
            html += '</p>';
        }
        if (inputs.length) {
            html += '<div class="workflow-v2-eoi-field-grid">';
            inputs.forEach(function(field) {
                var disabled = isCurrentStage ? '' : ' disabled';
                html += '<label class="workflow-v2-eoi-field"><span>' + escapeHtml(field.label || '') + '</span>';
                if (field.type === 'select') {
                    html += '<select class="js-eoi-workflow-field" data-field-key="' + escapeHtml(field.key || '') + '" data-eoi-id="' + escapeHtml(field.eoi_id || '') + '"' + disabled + '>';
                    html += '<option value="">Select…</option>';
                    var options = field.options || [];
                    if (Array.isArray(options)) {
                        options.forEach(function(option) {
                            var value = option;
                            var label = option;
                            if (option && typeof option === 'object') {
                                value = option.id || option.value || '';
                                label = option.name || option.label || value;
                            }
                            html += '<option value="' + escapeHtml(value) + '"' + (String(field.value || '') === String(value) ? ' selected' : '') + '>' + escapeHtml(label) + '</option>';
                        });
                    } else {
                        Object.keys(options).forEach(function(key) {
                            html += '<option value="' + escapeHtml(key) + '"' + (String(field.value || '') === String(key) ? ' selected' : '') + '>' + escapeHtml(options[key]) + '</option>';
                        });
                    }
                    html += '</select>';
                } else {
                    html += '<input class="js-eoi-workflow-field" type="' + escapeHtml(field.type || 'text') + '" value="' + escapeHtml(field.value || '') + '" data-field-key="' + escapeHtml(field.key || '') + '" data-eoi-id="' + escapeHtml(field.eoi_id || '') + '"' + disabled + '>';
                }
                html += '</label>';
            });
            html += '</div>';
        }
        wrap.innerHTML = html;
    }

    function updateEoiReopenControls(scope, stage, data, isCurrentStage) {
        var footer = scope.querySelector('.workflow-v2-footer');
        if (!footer) {
            return;
        }
        var existingBtn = footer.querySelector('#workflow-v2-eoi-reopen-stage');
        var existingHint = footer.querySelector('.workflow-v2-eoi-reopen-hint');
        if (existingBtn) {
            existingBtn.remove();
        }
        if (existingHint) {
            existingHint.remove();
        }
        if (isCurrentStage || !stage || !stage.isCompleted) {
            return;
        }
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'workflow-v2-eoi-reopen-btn';
        btn.id = 'workflow-v2-eoi-reopen-stage';
        btn.setAttribute('data-matter-id', getWorkflowMatterId(scope));
        btn.setAttribute('data-stage-id', String(stage.id));
        btn.textContent = 'Reopen this stage';
        var hint = document.createElement('span');
        hint.className = 'workflow-v2-eoi-reopen-hint';
        hint.textContent = 'Later stages must be completed again.';
        footer.appendChild(btn);
        footer.appendChild(hint);
    }

    function collectEoiWorkflowFields(scope) {
        var payload = { eois: {} };
        var fields = scope.querySelectorAll('.js-eoi-workflow-field');
        fields.forEach(function(input) {
            var key = input.getAttribute('data-field-key') || '';
            var eoiId = input.getAttribute('data-eoi-id') || '';
            var value = input.value;
            if (key.indexOf('eoi.') === 0) {
                var parts = key.split('.');
                var id = eoiId || parts[1];
                var attr = parts[2];
                if (!payload.eois[id]) {
                    payload.eois[id] = {};
                }
                payload.eois[id][attr] = value;
                return;
            }
            payload[key] = value;
        });
        return payload;
    }

    function visaPanelData(data) {
        return (data && data.visaPanel) ? data.visaPanel : null;
    }

    function visaFieldsForStage(data, stage) {
        var panel = visaPanelData(data);
        if (!panel || !stage || !panel.fields_by_stage) {
            return [];
        }
        return panel.fields_by_stage[stage.name] || [];
    }

    function countVisaMissingFields(scope, stage, data) {
        var fields = visaFieldsForStage(data, stage);
        var missing = 0;
        fields.forEach(function(field) {
            if (String(field.value || '').trim() === '') {
                missing += 1;
            }
        });
        var panel = visaPanelData(data);
        var sources = (panel && panel.request_sources) ? panel.request_sources : {};
        if (stage && sources[stage.name] && panel && (parseInt(panel.open_request_count, 10) || 0) > 0) {
            missing += 1;
        }
        return missing;
    }

    function renderVisaWorkflowFields(scope, stage, data, isCurrentStage) {
        var wrap = scope.querySelector('#workflow-v2-visa-fields');
        if (!wrap) {
            return;
        }
        var fields = visaFieldsForStage(data, stage);
        var html = '';
        if (fields.length) {
            html += '<div class="workflow-v2-eoi-field-grid">';
            fields.forEach(function(field) {
                var disabled = isCurrentStage ? '' : ' disabled';
                html += '<label class="workflow-v2-eoi-field"><span>' + escapeHtml(field.label || '') + '</span>';
                if (field.type === 'select') {
                    html += '<select class="js-visa-workflow-field" data-field-key="' + escapeHtml(field.key || '') + '"' + disabled + '>';
                    html += '<option value="">Select…</option>';
                    (field.options || []).forEach(function(option) {
                        html += '<option value="' + escapeHtml(option) + '"' + (String(field.value || '') === String(option) ? ' selected' : '') + '>' + escapeHtml(option) + '</option>';
                    });
                    html += '</select>';
                } else {
                    html += '<input class="js-visa-workflow-field" type="' + escapeHtml(field.type || 'text') + '" value="' + escapeHtml(field.value || '') + '" data-field-key="' + escapeHtml(field.key || '') + '"' + disabled + '>';
                }
                html += '</label>';
            });
            html += '</div>';
        }
        wrap.innerHTML = html;
    }

    function visaDuePillClass(dueClass) {
        if (dueClass === 'r') {
            return 'urgent';
        }
        if (dueClass === 'a') {
            return 'soon';
        }
        return 'check';
    }

    function visaRequestCardHtml(requestRow, canEdit, panel) {
        var types = (panel && panel.request_types) ? panel.request_types : [];
        var extensions = (panel && panel.request_extensions) ? panel.request_extensions : ['None', 'Requested', 'Approved', 'Declined'];
        var checks = (panel && panel.request_checks) ? panel.request_checks : {};
        var disabled = canEdit ? '' : ' disabled';
        if ((requestRow.status || '') !== 'Open') {
            return '<div class="workflow-v2-visa-rfi-closed"><span><b>' + escapeHtml(requestRow.type || '') + '</b> ' + escapeHtml(requestRow.ref || '') + '<br><span class="workflow-v2-eoi-empty">' + escapeHtml(requestRow.from || '') + (requestRow.received_display ? ', received ' + escapeHtml(requestRow.received_display) : '') + (requestRow.responded_display ? ', answered ' + escapeHtml(requestRow.responded_display) : '') + '</span></span><span class="workflow-v2-alert-pill">' + escapeHtml(requestRow.status || '') + '</span></div>';
        }
        var html = '<div class="workflow-v2-visa-rfi" data-request-id="' + escapeHtml(requestRow.id) + '"><div class="workflow-v2-visa-rfi-head"><h3>Request: ' + escapeHtml(requestRow.from || '') + '</h3>';
        if (requestRow.due_label) {
            html += '<span class="workflow-v2-alert-pill is-' + visaDuePillClass(requestRow.due_class) + '">' + escapeHtml(requestRow.due_label) + '</span>';
        }
        html += '</div><div class="workflow-v2-eoi-field-grid">';
        html += '<label class="workflow-v2-eoi-field"><span>Request type</span><select class="js-visa-workflow-request-field" data-request-id="' + escapeHtml(requestRow.id) + '" data-request-key="type"' + disabled + '>';
        types.forEach(function(typeName) {
            html += '<option value="' + escapeHtml(typeName) + '"' + (String(requestRow.type || '') === String(typeName) ? ' selected' : '') + '>' + escapeHtml(typeName) + '</option>';
        });
        html += '</select></label>';
        html += '<label class="workflow-v2-eoi-field"><span>Request reference</span><input class="js-visa-workflow-request-field" type="text" value="' + escapeHtml(requestRow.ref || '') + '" data-request-id="' + escapeHtml(requestRow.id) + '" data-request-key="ref"' + disabled + '></label>';
        html += '<label class="workflow-v2-eoi-field"><span>Date received *</span><input class="js-visa-workflow-request-field" type="date" value="' + escapeHtml(requestRow.received || '') + '" data-request-id="' + escapeHtml(requestRow.id) + '" data-request-key="received"' + disabled + '></label>';
        html += '<label class="workflow-v2-eoi-field"><span>Due date from letter *</span><input class="js-visa-workflow-request-field" type="date" value="' + escapeHtml(requestRow.due || '') + '" data-request-id="' + escapeHtml(requestRow.id) + '" data-request-key="due"' + disabled + '></label>';
        html += '<label class="workflow-v2-eoi-field"><span>Extension</span><select class="js-visa-workflow-request-field" data-request-id="' + escapeHtml(requestRow.id) + '" data-request-key="extension"' + disabled + '>';
        extensions.forEach(function(extensionName) {
            html += '<option value="' + escapeHtml(extensionName) + '"' + (String(requestRow.extension || 'None') === String(extensionName) ? ' selected' : '') + '>' + escapeHtml(extensionName) + '</option>';
        });
        html += '</select></label>';
        if ((requestRow.extension || '') === 'Approved') {
            html += '<label class="workflow-v2-eoi-field"><span>New due date *</span><input class="js-visa-workflow-request-field" type="date" value="' + escapeHtml(requestRow.new_due || '') + '" data-request-id="' + escapeHtml(requestRow.id) + '" data-request-key="new_due"' + disabled + '></label>';
        }
        html += '<label class="workflow-v2-eoi-field"><span>Response date *</span><input class="js-visa-workflow-request-field" type="date" value="' + escapeHtml(requestRow.responded || '') + '" data-request-id="' + escapeHtml(requestRow.id) + '" data-request-key="responded"' + disabled + '></label></div>';
        if ((requestRow.extension || '') === 'Requested') {
            html += '<p class="workflow-v2-eoi-warn">The original due date still applies until the extension is approved.</p>';
        }
        Object.keys(checks).forEach(function(checkKey) {
            html += '<label class="workflow-v2-visa-rfi-check"><input type="checkbox" class="js-visa-workflow-request-check" data-request-id="' + escapeHtml(requestRow.id) + '" data-request-check="' + escapeHtml(checkKey) + '"' + (requestRow.checks && requestRow.checks[checkKey] ? ' checked' : '') + disabled + '><span>' + escapeHtml(checks[checkKey]) + '</span></label>';
        });
        if (canEdit) {
            html += '<div class="workflow-v2-visa-rfi-actions"><button type="button" class="js-visa-workflow-request-dismiss" data-request-id="' + escapeHtml(requestRow.id) + '">No longer needed</button><button type="button" class="js-visa-workflow-request-complete" data-request-id="' + escapeHtml(requestRow.id) + '"' + (requestRow.can_complete ? '' : ' disabled') + '>Complete request &amp; return to stage</button></div>';
        }
        html += '</div>';
        return html;
    }

    function renderVisaWorkflowRequests(scope, stage, data, isCurrentStage) {
        var panel = visaPanelData(data);
        var currentWrap = scope.querySelector('#workflow-v2-visa-requests-current');
        var otherWrap = scope.querySelector('#workflow-v2-visa-requests-other');
        if (!currentWrap || !panel) {
            return;
        }
        var requests = panel.requests || [];
        var sources = panel.request_sources || {};
        var source = stage ? sources[stage.name] : null;
        var interactive = isWorkflowChecklistInteractive(scope);
        var canEdit = !!(interactive && isCurrentStage);
        var html = '';
        if (source && canEdit) {
            html += '<div class="workflow-v2-eoi-warn workflow-v2-visa-rfi-prompt"><span><b>Has the ' + (source === 'State / territory' ? 'state' : 'Department') + ' asked for more information?</b><br>Record it here. The file stays at this stage until the response is submitted.</span><button type="button" id="workflow-v2-visa-add-request">Request for further information received</button></div>';
        }
        requests.forEach(function(requestRow) {
            if (String(requestRow.stage_name || '') === String(stage && stage.name ? stage.name : '')) {
                html += visaRequestCardHtml(requestRow, canEdit, panel);
            }
        });
        currentWrap.innerHTML = html;
        if (otherWrap) {
            var others = requests.filter(function(requestRow) {
                return String(requestRow.stage_name || '') !== String(stage && stage.name ? stage.name : '');
            });
            if (!others.length) {
                otherWrap.innerHTML = '';
            } else {
                var otherHtml = '<section class="workflow-v2-eoi-card" id="workflow-v2-visa-other-requests"><h2 class="workflow-v2-eoi-card-title">Requests at other stages</h2>';
                others.forEach(function(requestRow) {
                    if ((requestRow.status || '') === 'Open') {
                        otherHtml += '<div class="workflow-v2-visa-rfi-other"><span><b>' + escapeHtml(requestRow.type || '') + '</b> ' + escapeHtml(requestRow.ref || '') + '<br><span class="workflow-v2-eoi-empty">' + escapeHtml(requestRow.stage_name || '') + '</span></span>';
                        if (requestRow.due_label) {
                            otherHtml += '<span class="workflow-v2-alert-pill is-' + visaDuePillClass(requestRow.due_class) + '">' + escapeHtml(requestRow.due_label) + '</span>';
                        }
                        otherHtml += '</div>';
                    } else {
                        otherHtml += visaRequestCardHtml(requestRow, false, panel);
                    }
                });
                otherHtml += '</section>';
                otherWrap.innerHTML = otherHtml;
            }
        }
        var outstandingText = scope.querySelector('#workflow-v2-outstanding-text');
        if (outstandingText && isCurrentStage && source && (parseInt(panel.open_request_count, 10) || 0) > 0) {
            outstandingText.textContent = 'Complete the open request first';
        }
    }

    function collectVisaWorkflowRequest(scope, requestId) {
        var payload = { request_id: requestId, checks: {} };
        scope.querySelectorAll('.js-visa-workflow-request-field[data-request-id="' + requestId + '"]').forEach(function(input) {
            var key = input.getAttribute('data-request-key') || '';
            if (key) {
                payload[key] = input.value;
            }
        });
        scope.querySelectorAll('.js-visa-workflow-request-check[data-request-id="' + requestId + '"]').forEach(function(input) {
            var key = input.getAttribute('data-request-check') || '';
            if (key) {
                payload.checks[key] = input.checked ? 1 : 0;
            }
        });
        return payload;
    }

    function updateVisaReopenControls(scope, stage, data, isCurrentStage) {
        var footer = scope.querySelector('.workflow-v2-footer');
        if (!footer) {
            return;
        }
        var existingBtn = footer.querySelector('#workflow-v2-visa-reopen-stage');
        var existingHint = footer.querySelector('.workflow-v2-visa-reopen-hint');
        if (existingBtn) {
            existingBtn.remove();
        }
        if (existingHint) {
            existingHint.remove();
        }
        if (isCurrentStage || !stage || !stage.isCompleted) {
            return;
        }
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'workflow-v2-eoi-reopen-btn';
        btn.id = 'workflow-v2-visa-reopen-stage';
        btn.setAttribute('data-matter-id', getWorkflowMatterId(scope));
        btn.setAttribute('data-stage-id', String(stage.id));
        btn.textContent = 'Reopen this stage';
        var hint = document.createElement('span');
        hint.className = 'workflow-v2-eoi-reopen-hint workflow-v2-visa-reopen-hint';
        hint.textContent = 'Later stages must be completed again.';
        footer.appendChild(btn);
        footer.appendChild(hint);
    }

    function collectVisaWorkflowFields(scope) {
        var payload = {};
        scope.querySelectorAll('.js-visa-workflow-field').forEach(function(input) {
            var key = input.getAttribute('data-field-key') || '';
            if (key) {
                payload[key] = input.value;
            }
        });
        var owner = scope.querySelector('.js-visa-workflow-owner');
        if (owner) {
            payload.person_responsible = owner.value;
        }
        return payload;
    }

    var visaWorkflowPanelBound = false;

    function bindVisaWorkflowPanel() {
        if (visaWorkflowPanelBound) {
            return;
        }
        visaWorkflowPanelBound = true;

        document.addEventListener('change', function(e) {
            var field = e.target.closest('.js-visa-workflow-field, .js-visa-workflow-owner');
            if (!field) {
                return;
            }
            var scope = field.closest('#workflow-tab');
            if (!scope || !isVisaWorkflowLayout(scope)) {
                return;
            }
            var urls = workflowUrls();
            if (!urls.visaWorkflowFields) {
                return;
            }
            var payload = collectVisaWorkflowFields(scope);
            payload.matter_id = getWorkflowMatterId(scope);
            postEoiWorkflow(urls.visaWorkflowFields, payload).then(function(result) {
                if (!result.ok || !result.data.status) {
                    alert((result.data && result.data.message) || 'Could not save workflow details.');
                    return;
                }
                refreshWorkflowTab();
            }).catch(function() {
                alert('Could not save workflow details.');
            });
        });

        document.addEventListener('click', function(e) {
            var reopenBtn = e.target.closest('#workflow-v2-visa-reopen-stage');
            if (!reopenBtn) {
                return;
            }
            var reopenScope = reopenBtn.closest('#workflow-tab');
            var reopenUrls = workflowUrls();
            if (!reopenScope || !reopenUrls.visaWorkflowReopenStage) {
                return;
            }
            postEoiWorkflow(reopenUrls.visaWorkflowReopenStage, {
                matter_id: reopenBtn.getAttribute('data-matter-id') || getWorkflowMatterId(reopenScope),
                workflow_stage_id: reopenBtn.getAttribute('data-stage-id')
            }).then(function(result) {
                if (!result.ok || !result.data.status) {
                    alert((result.data && result.data.message) || 'Could not reopen this stage.');
                    return;
                }
                refreshWorkflowTab();
            }).catch(function() {
                alert('Could not reopen this stage.');
            });
        });

        document.addEventListener('submit', function(e) {
            var form = e.target.closest('#workflow-v2-visa-task-form');
            if (!form) {
                return;
            }
            e.preventDefault();
            var scope = form.closest('#workflow-tab');
            var urls = workflowUrls();
            if (!scope || !urls.visaWorkflowTask) {
                return;
            }
            postEoiWorkflow(urls.visaWorkflowTask, {
                matter_id: getWorkflowMatterId(scope),
                title: form.querySelector('[name="title"]').value,
                task_type: form.querySelector('[name="task_type"]').value,
                due_date: form.querySelector('[name="due_date"]').value,
                officer_staff_id: form.querySelector('[name="officer_staff_id"]').value || null
            }).then(function(result) {
                if (!result.ok || !result.data.status) {
                    alert((result.data && result.data.message) || 'Could not add the task.');
                    return;
                }
                form.reset();
                refreshWorkflowTab();
            }).catch(function() {
                alert('Could not add the task.');
            });
        });

        document.addEventListener('change', function(e) {
            var toggle = e.target.closest('.js-visa-workflow-task-toggle');
            if (toggle) {
                var toggleScope = toggle.closest('#workflow-tab');
                var toggleUrls = workflowUrls();
                if (!toggleScope || !toggleUrls.visaWorkflowTaskToggle) {
                    return;
                }
                postEoiWorkflow(toggleUrls.visaWorkflowTaskToggle, {
                    matter_id: getWorkflowMatterId(toggleScope),
                    task_id: toggle.getAttribute('data-task-id')
                }).then(function(result) {
                    if (!result.ok || !result.data.status) {
                        toggle.checked = !toggle.checked;
                        alert((result.data && result.data.message) || 'Could not update the task.');
                        return;
                    }
                    refreshWorkflowTab();
                }).catch(function() {
                    toggle.checked = !toggle.checked;
                    alert('Could not update the task.');
                });
                return;
            }

            var requestField = e.target.closest('.js-visa-workflow-request-field, .js-visa-workflow-request-check');
            if (!requestField) {
                return;
            }
            var requestScope = requestField.closest('#workflow-tab');
            var requestUrls = workflowUrls();
            if (!requestScope || !requestUrls.visaWorkflowRequestUpdate || !isVisaWorkflowLayout(requestScope)) {
                return;
            }
            var requestId = requestField.getAttribute('data-request-id');
            var payload = collectVisaWorkflowRequest(requestScope, requestId);
            payload.matter_id = getWorkflowMatterId(requestScope);
            postEoiWorkflow(requestUrls.visaWorkflowRequestUpdate, payload).then(function(result) {
                if (!result.ok || !result.data.status) {
                    alert((result.data && result.data.message) || 'Could not save the request.');
                    return;
                }
                refreshWorkflowTab();
            }).catch(function() {
                alert('Could not save the request.');
            });
        });

        document.addEventListener('click', function(e) {
            var removeBtn = e.target.closest('.js-visa-workflow-task-remove');
            if (removeBtn) {
                var removeScope = removeBtn.closest('#workflow-tab');
                var removeUrls = workflowUrls();
                if (!removeScope || !removeUrls.visaWorkflowTaskRemove) {
                    return;
                }
                postEoiWorkflow(removeUrls.visaWorkflowTaskRemove, {
                    matter_id: getWorkflowMatterId(removeScope),
                    task_id: removeBtn.getAttribute('data-task-id')
                }).then(function(result) {
                    if (!result.ok || !result.data.status) {
                        alert((result.data && result.data.message) || 'Could not remove the task.');
                        return;
                    }
                    refreshWorkflowTab();
                }).catch(function() {
                    alert('Could not remove the task.');
                });
                return;
            }

            var addRequestBtn = e.target.closest('#workflow-v2-visa-add-request');
            if (addRequestBtn) {
                var addScope = addRequestBtn.closest('#workflow-tab');
                var addUrls = workflowUrls();
                if (!addScope || !addUrls.visaWorkflowRequest) {
                    return;
                }
                postEoiWorkflow(addUrls.visaWorkflowRequest, {
                    matter_id: getWorkflowMatterId(addScope)
                }).then(function(result) {
                    if (!result.ok || !result.data.status) {
                        alert((result.data && result.data.message) || 'Could not add the request.');
                        return;
                    }
                    if (result.data.message) {
                        alert(result.data.message);
                    }
                    refreshWorkflowTab();
                }).catch(function() {
                    alert('Could not add the request.');
                });
                return;
            }

            var completeBtn = e.target.closest('.js-visa-workflow-request-complete');
            if (completeBtn) {
                var completeScope = completeBtn.closest('#workflow-tab');
                var completeUrls = workflowUrls();
                if (!completeScope || !completeUrls.visaWorkflowRequestComplete) {
                    return;
                }
                postEoiWorkflow(completeUrls.visaWorkflowRequestComplete, {
                    matter_id: getWorkflowMatterId(completeScope),
                    request_id: completeBtn.getAttribute('data-request-id')
                }).then(function(result) {
                    if (!result.ok || !result.data.status) {
                        alert((result.data && result.data.message) || 'Could not complete the request.');
                        return;
                    }
                    refreshWorkflowTab();
                }).catch(function() {
                    alert('Could not complete the request.');
                });
                return;
            }

            var dismissBtn = e.target.closest('.js-visa-workflow-request-dismiss');
            if (!dismissBtn) {
                return;
            }
            var dismissScope = dismissBtn.closest('#workflow-tab');
            var dismissUrls = workflowUrls();
            if (!dismissScope || !dismissUrls.visaWorkflowRequestDismiss) {
                return;
            }
            postEoiWorkflow(dismissUrls.visaWorkflowRequestDismiss, {
                matter_id: getWorkflowMatterId(dismissScope),
                request_id: dismissBtn.getAttribute('data-request-id')
            }).then(function(result) {
                if (!result.ok || !result.data.status) {
                    alert((result.data && result.data.message) || 'Could not update the request.');
                    return;
                }
                refreshWorkflowTab();
            }).catch(function() {
                alert('Could not update the request.');
            });
        });
    }

    function persistEoiPanelData(scope, updater) {
        var data = parseWorkflowV2StagesData(scope);
        if (!data) {
            return;
        }
        updater(data);
        var scriptEl = scope.querySelector('#workflow-v2-stages-data');
        if (scriptEl) {
            scriptEl.textContent = JSON.stringify(data);
        }
    }

    function postEoiWorkflow(url, body) {
        return fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'Accept': 'application/json'
            },
            body: JSON.stringify(body)
        }).then(function(r) {
            return r.json().then(function(payload) {
                return { ok: r.ok, data: payload };
            });
        });
    }

    var eoiWorkflowPanelBound = false;

    function bindEoiWorkflowPanel() {
        if (eoiWorkflowPanelBound) {
            return;
        }
        eoiWorkflowPanelBound = true;

        document.addEventListener('change', function(e) {
            var field = e.target.closest('.js-eoi-workflow-field');
            if (!field) {
                return;
            }
            var scope = field.closest('#workflow-tab');
            if (!scope || !isEoiWorkflowLayout(scope)) {
                return;
            }
            var urls = workflowUrls();
            if (!urls.eoiWorkflowFields) {
                return;
            }
            var payload = collectEoiWorkflowFields(scope);
            payload.matter_id = getWorkflowMatterId(scope);
            postEoiWorkflow(urls.eoiWorkflowFields, payload).then(function(result) {
                if (!result.ok || !result.data.status) {
                    alert((result.data && result.data.message) || 'Could not save workflow details.');
                    return;
                }
                persistEoiPanelData(scope, function(data) {
                    if (!data.eoiPanel) {
                        data.eoiPanel = { fields_by_stage: {} };
                    }
                    var panel = scope.querySelector('#workflow-v2-panel');
                    var stageId = panel ? panel.getAttribute('data-view-stage-id') : data.currentStageId;
                    var stage = data.stages.find(function(s) { return String(s.id) === String(stageId); });
                    if (!stage) {
                        return;
                    }
                    var fields = eoiFieldsForStage(data, stage);
                    var collected = collectEoiWorkflowFields(scope);
                    fields.forEach(function(item) {
                        if (item.kind !== 'field') {
                            return;
                        }
                        if (item.key && item.key.indexOf('eoi.') === 0) {
                            var parts = item.key.split('.');
                            item.value = (((collected.eois || {})[parts[1]] || {})[parts[2]]) || '';
                        } else if (item.key) {
                            item.value = collected[item.key] || '';
                        }
                    });
                    data.eoiPanel.fields_by_stage[stage.name] = fields;
                    if (field.getAttribute('data-field-key') === 'invite_eoi_id') {
                        refreshWorkflowTab();
                    }
                });
                var panel = scope.querySelector('#workflow-v2-panel');
                var viewStageId = panel ? panel.getAttribute('data-view-stage-id') : null;
                if (viewStageId) {
                    showWorkflowV2Stage(viewStageId, scope);
                }
            }).catch(function() {
                alert('Could not save workflow details.');
            });
        });

        document.addEventListener('submit', function(e) {
            var form = e.target.closest('#workflow-v2-eoi-task-form');
            if (!form) {
                return;
            }
            e.preventDefault();
            var scope = form.closest('#workflow-tab');
            var urls = workflowUrls();
            if (!scope || !urls.eoiWorkflowTask) {
                return;
            }
            postEoiWorkflow(urls.eoiWorkflowTask, {
                matter_id: getWorkflowMatterId(scope),
                title: form.querySelector('[name="title"]').value,
                task_type: form.querySelector('[name="task_type"]').value,
                due_date: form.querySelector('[name="due_date"]').value,
                officer_staff_id: form.querySelector('[name="officer_staff_id"]').value || null
            }).then(function(result) {
                if (!result.ok || !result.data.status) {
                    alert((result.data && result.data.message) || 'Could not add the task.');
                    return;
                }
                form.reset();
                refreshWorkflowTab();
            }).catch(function() {
                alert('Could not add the task.');
            });
        });

        document.addEventListener('change', function(e) {
            var toggle = e.target.closest('.js-eoi-workflow-task-toggle');
            if (!toggle) {
                return;
            }
            var scope = toggle.closest('#workflow-tab');
            var urls = workflowUrls();
            if (!scope || !urls.eoiWorkflowTaskToggle) {
                return;
            }
            postEoiWorkflow(urls.eoiWorkflowTaskToggle, {
                matter_id: getWorkflowMatterId(scope),
                task_id: toggle.getAttribute('data-task-id')
            }).then(function(result) {
                if (!result.ok || !result.data.status) {
                    toggle.checked = !toggle.checked;
                    alert((result.data && result.data.message) || 'Could not update the task.');
                    return;
                }
                refreshWorkflowTab();
            }).catch(function() {
                toggle.checked = !toggle.checked;
                alert('Could not update the task.');
            });
        });

        document.addEventListener('click', function(e) {
            var removeBtn = e.target.closest('.js-eoi-workflow-task-remove');
            if (removeBtn) {
                var scope = removeBtn.closest('#workflow-tab');
                var urls = workflowUrls();
                if (!scope || !urls.eoiWorkflowTaskRemove) {
                    return;
                }
                postEoiWorkflow(urls.eoiWorkflowTaskRemove, {
                    matter_id: getWorkflowMatterId(scope),
                    task_id: removeBtn.getAttribute('data-task-id')
                }).then(function(result) {
                    if (!result.ok || !result.data.status) {
                        alert((result.data && result.data.message) || 'Could not remove the task.');
                        return;
                    }
                    refreshWorkflowTab();
                }).catch(function() {
                    alert('Could not remove the task.');
                });
                return;
            }

            var reopenBtn = e.target.closest('#workflow-v2-eoi-reopen-stage');
            if (!reopenBtn) {
                return;
            }
            var reopenScope = reopenBtn.closest('#workflow-tab');
            var reopenUrls = workflowUrls();
            if (!reopenScope || !reopenUrls.eoiWorkflowReopenStage) {
                return;
            }
            postEoiWorkflow(reopenUrls.eoiWorkflowReopenStage, {
                matter_id: reopenBtn.getAttribute('data-matter-id') || getWorkflowMatterId(reopenScope),
                workflow_stage_id: reopenBtn.getAttribute('data-stage-id')
            }).then(function(result) {
                if (!result.ok || !result.data.status) {
                    alert((result.data && result.data.message) || 'Could not reopen this stage.');
                    return;
                }
                refreshWorkflowTab();
            }).catch(function() {
                alert('Could not reopen this stage.');
            });
        });
    }

    function showWorkflowV2Stage(stageId, root) {
        var scope = root || document.getElementById('workflow-tab') || document;
        var data = parseWorkflowV2StagesData(scope);
        if (!data || !data.stages) {
            return;
        }

        var stage = data.stages.find(function(s) {
            return String(s.id) === String(stageId);
        });
        if (!stage) {
            return;
        }

        var panel = scope.querySelector
            ? scope.querySelector('#workflow-v2-panel')
            : document.getElementById('workflow-v2-panel');
        var eyebrow = scope.querySelector('#workflow-v2-panel-eyebrow');
        var title = scope.querySelector('#workflow-v2-panel-title');
        var badges = scope.querySelector('#workflow-v2-panel-badges');
        var pendingFrom = scope.querySelector('#workflow-v2-pending-from');
        var completionRule = scope.querySelector('#workflow-v2-panel-completion-rule');
        var completionRuleText = scope.querySelector('#workflow-v2-completion-rule-text');
        var checklistContainer = scope.querySelector('#workflow-v2-checklist-container');
        var fileNote = scope.querySelector('#workflow-v2-file-note-section');
        var advanceBtn = scope.querySelector('.js-workflow-advance-btn.workflow-v2-advance-btn')
            || scope.querySelector('#workflow-tab-proceed-to-next-stage')
            || scope.querySelector('#client-portal-activities-proceed-to-next-stage')
            || scope.querySelector('.js-workflow-advance-btn')
            || (scope.id === 'client_portal-tab' ? document.getElementById('proceed-to-next-stage') : null)
            || getWorkflowTabAdvanceButton();

        if (panel) {
            panel.setAttribute('data-view-stage-id', String(stage.id));
        }
        var eoiLayout = isEoiWorkflowLayout(scope);
        var visaLayout = isVisaWorkflowLayout(scope);
        var htmlLayout = eoiLayout || visaLayout;
        if (eyebrow) {
            eyebrow.textContent = 'Stage ' + stage.index + ' of ' + (data.totalStages || data.stages.length);
        }
        if (title) {
            title.textContent = htmlLayout
                ? ((stage.index || '') + '. ' + (stage.name || 'N/A'))
                : (stage.name || 'N/A');
        }

        applyWorkflowV2PortalMapping(scope, stage);

        var display = stage.stageDisplay || {};
        var isCurrentStage = String(stage.id) === String(data.currentStageId);
        if (pendingFrom && display.pending_from) {
            pendingFrom.textContent = display.pending_from;
        }
        if (badges) {
            if (display.pending_from) {
                badges.style.display = '';
                if (pendingFrom) {
                    pendingFrom.textContent = display.pending_from;
                }
            } else {
                badges.style.display = 'none';
            }
        }
        var pendingPill = scope.querySelector('.workflow-v2-eoi-pending-pill');
        if (pendingPill) {
            pendingPill.style.display = display.pending_from ? '' : 'none';
        }
        if (completionRule) {
            if (display.completion_rule) {
                completionRule.style.display = '';
                if (completionRuleText) {
                    completionRuleText.textContent = display.completion_rule;
                }
            } else {
                completionRule.style.display = 'none';
            }
        }
        if (checklistContainer) {
            var interactive = isWorkflowChecklistInteractive(scope);
            checklistContainer.setAttribute('data-readonly', (interactive && isCurrentStage) ? '0' : '1');
            checklistContainer.innerHTML = renderWorkflowV2Checklist(stage.checklistRows || [], {
                interactive: interactive && isCurrentStage,
                readOnly: !interactive || !isCurrentStage,
                eoiLayout: htmlLayout
            });
        }
        if (eoiLayout) {
            renderEoiWorkflowFields(scope, stage, data, isCurrentStage);
            updateEoiReopenControls(scope, stage, data, isCurrentStage);
        }
        if (visaLayout) {
            renderVisaWorkflowFields(scope, stage, data, isCurrentStage);
            renderVisaWorkflowRequests(scope, stage, data, isCurrentStage);
            updateVisaReopenControls(scope, stage, data, isCurrentStage);
        }
        if (fileNote) {
            fileNote.style.display = display.file_note_section ? '' : 'none';
            var historyEl = fileNote.querySelector('#workflow-v2-file-note-history');
            var fileNoteTextarea = fileNote.querySelector('#workflow-v2-file-note-input')
                || fileNote.querySelector('textarea');
            var noteBody = stage.fileNoteBody || '';
            if (historyEl) {
                historyEl.textContent = noteBody;
                historyEl.classList.toggle('is-empty', !noteBody);
                historyEl.style.display = noteBody ? '' : 'none';
            }
            if (fileNoteTextarea) {
                // New-entry field: clear when switching stages; history shown above
                fileNoteTextarea.value = '';
                fileNoteTextarea.disabled = isWorkflowChecklistInteractive(scope) && !isCurrentStage;
            }
        }
        var eoiMissing = eoiLayout ? countEoiMissingFields(scope, stage, data) : 0;
        var visaMissing = visaLayout ? countVisaMissingFields(scope, stage, data) : 0;
        updateWorkflowV2Outstanding((parseInt(stage.outstandingRequired, 10) || 0) + eoiMissing + visaMissing, scope);

        var currentStageData = data.stages.find(function(s) {
            return String(s.id) === String(data.currentStageId);
        });
        var currentOutstanding = currentStageData
            ? (currentStageData.outstandingRequired || 0)
            : (stage.outstandingRequired || 0);
        if (eoiLayout && currentStageData) {
            currentOutstanding += countEoiMissingFields(scope, currentStageData, data);
        }
        if (visaLayout && currentStageData) {
            currentOutstanding += countVisaMissingFields(scope, currentStageData, data);
        }
        var hasNextStage = !!(currentStageData && data.stages.some(function(s) {
            return s.index > currentStageData.index;
        }));
        setWorkflowAdvanceButtonState(
            advanceBtn,
            isCurrentStage,
            currentOutstanding,
            !hasNextStage
        );
        if (htmlLayout && advanceBtn && advanceBtn.classList.contains('workflow-v2-advance-btn')) {
            advanceBtn.textContent = hasNextStage ? 'Complete stage' : 'Close file';
        }

        var stageItems = scope.querySelectorAll
            ? scope.querySelectorAll('.workflow-v2-stage-item[data-stage-id]')
            : document.querySelectorAll('.workflow-v2-stage-item[data-stage-id]');
        stageItems.forEach(function(item) {
            var isViewing = String(item.getAttribute('data-stage-id')) === String(stage.id);
            item.classList.toggle('is-viewing', isViewing);
            item.setAttribute('aria-current', isViewing ? 'step' : 'false');
        });
    }

    var workflowV2StageNavBound = false;

    function bindWorkflowV2StageNavigation(root) {
        if (workflowV2StageNavBound) {
            return;
        }
        workflowV2StageNavBound = true;

        document.addEventListener('click', function(e) {
            var item = e.target.closest('.workflow-v2-stage-item[data-stage-id]');
            if (!item) {
                return;
            }
            var scope = item.closest('#workflow-tab') || item.closest('#client_portal-tab');
            if (!scope) {
                return;
            }
            updateWorkflowV2StageFromItem(item, scope.id === 'workflow-tab' ? scope : (scope.querySelector('#workflow-tab') || scope));
        });

        document.addEventListener('keydown', function(e) {
            if (e.key !== 'Enter' && e.key !== ' ') {
                return;
            }
            var item = e.target.closest('.workflow-v2-stage-item[data-stage-id]');
            if (!item) {
                return;
            }
            var scope = item.closest('#workflow-tab') || item.closest('#client_portal-tab');
            if (!scope) {
                return;
            }
            e.preventDefault();
            updateWorkflowV2StageFromItem(item, scope.id === 'workflow-tab' ? scope : scope);
        });
    }

    function updateWorkflowV2StageFromItem(item, root) {
        if (!item) {
            return;
        }
        if (item.classList.contains('is-locked') || item.getAttribute('aria-disabled') === 'true') {
            return;
        }
        var stageId = item.getAttribute('data-stage-id');
        if (!stageId) {
            return;
        }
        var scope = root || item.closest('#workflow-tab') || item.closest('#client_portal-tab')
            || document.getElementById('workflow-tab') || document.getElementById('client_portal-tab') || document;
        if (isWorkflowChecklistInteractive(scope)) {
            var data = parseWorkflowV2StagesData(scope);
            var stage = data && data.stages
                ? data.stages.find(function(s) { return String(s.id) === String(stageId); })
                : null;
            if (stage && stage.isFuture) {
                return;
            }
            var status = item.getAttribute('data-stage-status');
            if (status === 'future') {
                return;
            }
        }
        showWorkflowV2Stage(stageId, scope);
    }

    function applyChecklistCompletionToStageData(scope, payload) {
        var data = parseWorkflowV2StagesData(scope);
        if (!data || !data.stages || !payload) {
            return data;
        }
        var currentId = data.currentStageId;
        data.stages.forEach(function(stage) {
            if (String(stage.id) !== String(currentId)) {
                return;
            }
            if (payload.checklistRows) {
                stage.checklistRows = payload.checklistRows;
            }
            if (typeof payload.outstandingRequired !== 'undefined') {
                stage.outstandingRequired = payload.outstandingRequired;
            }
            if (typeof payload.activeChecklistIndex !== 'undefined') {
                stage.activeChecklistIndex = payload.activeChecklistIndex;
            }
        });
        var scriptEl = scope.querySelector
            ? scope.querySelector('#workflow-v2-stages-data')
            : document.getElementById('workflow-v2-stages-data');
        if (scriptEl) {
            scriptEl.textContent = JSON.stringify(data);
        }
        return data;
    }

    function completeWorkflowChecklistItem(checkbox, root) {
        var urls = workflowUrls();
        if (!urls.completeWorkflowChecklist) {
            alert('Workflow configuration error. Please refresh the page.');
            checkbox.checked = false;
            return;
        }

        var checklistId = checkbox.getAttribute('data-checklist-id');
        var matterId = getWorkflowMatterId(root);
        if (!checklistId || !matterId) {
            checkbox.checked = false;
            alert('Checklist item is not ready to complete yet.');
            return;
        }

        checkbox.disabled = true;
        checkbox.checked = true;

        var payload = {
            matter_id: matterId,
            checklist_id: checklistId
        };
        var portalRoot = (root && root.id === 'client_portal-tab')
            ? root
            : (checkbox.closest ? checkbox.closest('#client_portal-tab') : null);
        if (portalRoot || getActiveTabId() === 'client_portal') {
            payload.source = 'client_portal';
        }

        fetch(urls.completeWorkflowChecklist, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'Accept': 'application/json'
            },
            body: JSON.stringify(payload)
        })
        .then(function(r) {
            return r.json().then(function(data) {
                return { ok: r.ok, data: data };
            });
        })
        .then(function(result) {
            var data = result.data || {};
            if (!result.ok || !data.status) {
                checkbox.checked = false;
                checkbox.disabled = false;
                alert(data.message || 'Failed to complete checklist item.');
                return;
            }

            var scope = root || checkbox.closest('#workflow-tab')
                || checkbox.closest('#client_portal-tab')
                || getWorkflowInteractiveRoot(checkbox)
                || document;
            applyChecklistCompletionToStageData(scope, data);
            var panel = scope.querySelector
                ? scope.querySelector('#workflow-v2-panel')
                : document.getElementById('workflow-v2-panel');
            var viewStageId = panel
                ? panel.getAttribute('data-view-stage-id')
                : null;
            if (viewStageId) {
                showWorkflowV2Stage(viewStageId, scope);
            }
        })
        .catch(function(err) {
            console.error(err);
            checkbox.checked = false;
            checkbox.disabled = false;
            alert('An error occurred while completing the checklist item.');
        });
    }

    var workflowChecklistBound = false;

    function bindWorkflowChecklistInteractions() {
        if (workflowChecklistBound) {
            return;
        }
        workflowChecklistBound = true;

        document.addEventListener('click', function(e) {
            var checkbox = e.target.closest('.workflow-v2-checklist-checkbox');
            if (!checkbox) {
                return;
            }

            var scope = checkbox.closest('#workflow-tab') || checkbox.closest('#client_portal-tab');
            if (!scope || !isWorkflowChecklistInteractive(scope)) {
                return;
            }

            // Always intercept — browser may already flip checked before this handler runs
            e.preventDefault();

            if (checkbox.disabled) {
                return;
            }

            var item = checkbox.closest('.workflow-v2-checklist-item');
            if (item && item.classList.contains('is-done')) {
                checkbox.checked = true;
                return;
            }

            // Reset any native toggle; completion flow owns checked state after the request
            checkbox.checked = false;
            completeWorkflowChecklistItem(checkbox, scope);
        });
    }

    var workflowFileNoteBound = false;

    function applyFileNoteToStageData(scope, stageId, body) {
        var data = parseWorkflowV2StagesData(scope);
        if (!data || !data.stages) {
            return;
        }
        data.stages.forEach(function(stage) {
            if (String(stage.id) === String(stageId)) {
                stage.fileNoteBody = body || '';
            }
        });
        var scriptEl = scope.querySelector
            ? scope.querySelector('#workflow-v2-stages-data')
            : document.getElementById('workflow-v2-stages-data');
        if (scriptEl) {
            scriptEl.textContent = JSON.stringify(data);
        }
    }

    /**
     * Save pending interactive file note (if any). Resolves even when there is nothing to save.
     * Rejects only when a note was entered but save failed.
     */
    function savePendingWorkflowFileNote(optionalScope) {
        var scope = optionalScope || getWorkflowInteractiveRoot();
        if (!scope || !isWorkflowChecklistInteractive(scope)) {
            return Promise.resolve(null);
        }

        var urls = workflowUrls();
        var textarea = scope.querySelector('#workflow-v2-file-note-input');
        var fileNoteSection = scope.querySelector('#workflow-v2-file-note-section');
        if (!textarea || !fileNoteSection || fileNoteSection.style.display === 'none' || textarea.disabled) {
            return Promise.resolve(null);
        }

        var note = String(textarea.value || '').trim();
        if (!note) {
            return Promise.resolve(null);
        }

        if (!urls.saveWorkflowFileNote) {
            return Promise.reject(new Error('Workflow configuration error. Please refresh the page.'));
        }

        var matterId = getWorkflowMatterId(scope);
        var panel = scope.querySelector('#workflow-v2-panel');
        var stageId = panel ? panel.getAttribute('data-view-stage-id') : '';
        var data = parseWorkflowV2StagesData(scope);
        if (!stageId && data) {
            stageId = data.currentStageId ? String(data.currentStageId) : '';
        }

        if (!matterId || !stageId) {
            return Promise.reject(new Error('Unable to save file note for this stage.'));
        }

        return fetch(urls.saveWorkflowFileNote, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'Accept': 'application/json'
            },
            body: JSON.stringify({
                matter_id: matterId,
                workflow_stage_id: stageId,
                note: note
            })
        })
        .then(function(r) {
            return r.json().then(function(payload) {
                return { ok: r.ok, data: payload };
            });
        })
        .then(function(result) {
            var payload = result.data || {};
            if (!result.ok || !payload.status) {
                throw new Error(payload.message || 'Failed to save file note.');
            }
            var body = payload.file_note_body || '';
            applyFileNoteToStageData(scope, stageId, body);
            var historyEl = scope.querySelector('#workflow-v2-file-note-history');
            if (historyEl) {
                historyEl.textContent = body;
                historyEl.classList.toggle('is-empty', !body);
                historyEl.style.display = body ? '' : 'none';
            }
            textarea.value = '';
            return payload;
        });
    }

    function hasOutstandingRequiredInScope(scope) {
        if (!scope || !isWorkflowChecklistInteractive(scope)) {
            return false;
        }
        var stageData = parseWorkflowV2StagesData(scope);
        var currentStage = stageData && stageData.stages
            ? stageData.stages.find(function(s) {
                return String(s.id) === String(stageData.currentStageId);
            })
            : null;
        var outstanding = currentStage ? (parseInt(currentStage.outstandingRequired, 10) || 0) : 0;
        if (isEoiWorkflowLayout(scope) && currentStage) {
            outstanding += countEoiMissingFields(scope, currentStage, stageData);
        }
        if (isVisaWorkflowLayout(scope) && currentStage) {
            outstanding += countVisaMissingFields(scope, currentStage, stageData);
        }
        return outstanding > 0;
    }

    function proceedWorkflowTabAfterFileNote(matterId, nextStageName, nextBtn, optionalScope) {
        var scope = optionalScope || getWorkflowInteractiveRoot(nextBtn);
        savePendingWorkflowFileNote(scope)
            .then(function() {
                if (!isVisaWorkflowLayout(scope) && nextStageName && nextStageName.toLowerCase() === 'decision received') {
                    return ensureWorkflowClientDetailModal('decision-received-modal')
                        .then(function() {
                            openDecisionReceivedModal(matterId);
                        })
                        .catch(function(err) {
                            alert(workflowModalLoadErrorMessage(err));
                        });
                }
                doProceedToNextStage(matterId, null, null, nextBtn);
            })
            .catch(function(err) {
                alert((err && err.message) ? err.message : 'Failed to save file note.');
            });
    }

    function initWorkflowV2Root(root) {
        if (!root || !root.querySelector || !root.querySelector('#workflow-v2-body')) {
            return;
        }

        refreshWorkflowV2Icons(root);
        var panel = root.querySelector('#workflow-v2-panel');
        if (panel) {
            var viewStageId = panel.getAttribute('data-view-stage-id');
            if (viewStageId) {
                showWorkflowV2Stage(viewStageId, root);
            } else {
                var advanceBtn = root.querySelector('#workflow-tab-proceed-to-next-stage')
                    || root.querySelector('#client-portal-activities-proceed-to-next-stage')
                    || root.querySelector('.js-workflow-advance-btn')
                    || (root.id === 'client_portal-tab' ? document.getElementById('proceed-to-next-stage') : null);
                var data = parseWorkflowV2StagesData(root);
                var currentStageData = data && data.stages
                    ? data.stages.find(function(s) {
                        return String(s.id) === String(data.currentStageId);
                    })
                    : null;
                var outstanding = currentStageData ? (currentStageData.outstandingRequired || 0) : 0;
                var hasNext = !!(currentStageData && data.stages.some(function(s) {
                    return s.index > currentStageData.index;
                }));
                setWorkflowAdvanceButtonState(advanceBtn, true, outstanding, !hasNext);
            }
        }
    }

    function initWorkflowV2StageNavigation() {
        bindWorkflowV2StageNavigation();
        bindWorkflowChecklistInteractions();
        bindEoiWorkflowPanel();
        bindVisaWorkflowPanel();
        initWorkflowV2Root(document.getElementById('workflow-tab'));
        initWorkflowV2Root(document.getElementById('client_portal-tab'));
    }

    function refreshWorkflowTab() {
        return ensureWorkflowTabLoaded(true).then(function() {
            ensureStageNavBackButtonVisible();
            initWorkflowV2StageNavigation();
            return refreshSidebarMatterStatus();
        }).then(function() {
            refreshActivityFeedIfVisible();
        });
    }

    function onWorkflowTabSuccess(message) {
        if (message) {
            alert(message);
        }
        return refreshWorkflowTab().catch(function(err) {
            console.error('[WorkflowTab] Partial refresh failed, falling back to full reload', err);
            window.location.reload();
        });
    }

    function onClientPortalStageUpdateSuccess(message) {
        if (message) {
            alert(message);
        }
        return refreshClientPortalTab().catch(function(err) {
            console.error('[WorkflowTab] Client portal partial refresh failed, falling back to full reload', err);
            window.location.reload();
        });
    }

    function onBackToPreviousStageSuccess(btn, message) {
        var activeTab = getActiveTabId();
        if (message) {
            alert(message);
        }

        if (activeTab === 'workflow' || btn.id === 'workflow-tab-back-to-previous-stage') {
            return refreshWorkflowTab().catch(function(err) {
                console.error('[WorkflowTab] Partial refresh after back failed, falling back to full reload', err);
                window.location.reload();
            });
        }

        if (activeTab === 'client_portal' || btn.id === 'back-to-previous-stage') {
            return refreshClientPortalTab().catch(function(err) {
                console.error('[WorkflowTab] Client portal partial refresh after back failed, falling back to full reload', err);
                window.location.reload();
            });
        }

        window.location.reload();
    }

    function handleBackToPreviousStage(btn) {
        var urls = workflowUrls();
        if (!urls.updatePreviousStage) {
            alert('Workflow configuration error. Please refresh the page.');
            return;
        }

        var matterId = btn.getAttribute('data-matter-id');
        if (!matterId) {
            alert('Error: Matter ID not found');
            return;
        }
        if (!confirm('Are you sure you want to move back to the previous stage?')) {
            return;
        }

        var orig = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = crmI('fas fa-spinner fa-spin');

        var payload = { matter_id: matterId };
        if (getActiveTabId() === 'client_portal' || btn.id === 'back-to-previous-stage') {
            payload.source = 'client_portal';
        }

        fetch(urls.updatePreviousStage, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'Accept': 'application/json'
            },
            body: JSON.stringify(payload)
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data.status) {
                onBackToPreviousStageSuccess(
                    btn,
                    data.message || 'Matter has been successfully moved to the previous stage.'
                );
            } else {
                alert(data.message || 'Failed to move to previous stage.');
                btn.disabled = false;
                btn.innerHTML = orig;
                if (data.is_first_stage) {
                    btn.disabled = true;
                }
            }
        })
        .catch(function(err) {
            console.error(err);
            alert('An error occurred.');
            btn.disabled = false;
            btn.innerHTML = orig;
        });
    }

    function saveMatterDeadline(matterId, setDeadline, deadline, onComplete) {
        var urls = workflowUrls();
        if (!matterId || !urls.updateDeadline) {
            if (typeof onComplete === 'function') {
                onComplete(false);
            }
            return;
        }

        var payload = { matter_id: matterId, set_deadline: setDeadline };
        if (setDeadline && deadline) {
            payload.deadline = deadline;
        }

        fetch(urls.updateDeadline, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'Accept': 'application/json'
            },
            body: JSON.stringify(payload)
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data.status) {
                if (typeof $ !== 'undefined') {
                    $('#workflow-set-deadline-modal').modal('hide');
                }
                onWorkflowTabSuccess(null);
                if (typeof onComplete === 'function') {
                    onComplete(true);
                }
            } else {
                alert(data.message || 'Failed to update deadline.');
                if (typeof onComplete === 'function') {
                    onComplete(false);
                }
            }
        })
        .catch(function(err) {
            console.error(err);
            alert('An error occurred.');
            if (typeof onComplete === 'function') {
                onComplete(false);
            }
        });
    }

    function doProceedToNextStage(matterId, decisionOutcome, decisionNote, btnEl) {
        var urls = workflowUrls();
        if (!urls.updateNextStage) {
            alert('Workflow configuration error. Please refresh the page.');
            return;
        }

        var btn = btnEl || getWorkflowTabAdvanceButton();
        var isClientPortal = !!(btn && (
            btn.id === 'proceed-to-next-stage'
            || btn.id === 'client-portal-activities-proceed-to-next-stage'
            || (btn.closest && btn.closest('#client_portal-tab'))
        ));
        var orig = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = crmI('fas fa-spinner fa-spin');
        }

        var payload = { matter_id: matterId };
        if (isClientPortal) {
            payload.source = 'client_portal';
        }
        if (decisionOutcome) payload.decision_outcome = decisionOutcome;
        if (decisionNote) payload.decision_note = decisionNote;

        fetch(urls.updateNextStage, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'Accept': 'application/json'
            },
            body: JSON.stringify(payload)
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data.status) {
                var successMessage = data.message || 'Matter has been successfully moved to the next stage.';
                if (isClientPortal) {
                    onClientPortalStageUpdateSuccess(successMessage);
                } else {
                    onWorkflowTabSuccess(successMessage);
                }
            } else {
                alert(data.message || 'Failed to move to next stage.');
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = orig;
                    if (data.is_last_stage) btn.disabled = true;
                }
            }
        })
        .catch(function(err) {
            console.error(err);
            alert('An error occurred.');
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = orig;
            }
        });
    }

    function getActiveClientDetailTab() {
        var active = document.querySelector('.client-nav-button.active');
        return active ? (active.getAttribute('data-tab') || '') : '';
    }

    /**
     * Decision Received modal submit — lives in always-loaded workflow-tab.js so Workflow
     * works even when Client Portal (lazy) has never been opened.
     */
    function submitDecisionReceivedForm(submitBtn) {
        var urls = workflowUrls();
        if (!urls.updateNextStage) {
            alert('Workflow configuration error. Please refresh the page.');
            return;
        }

        var outcomeEl = document.getElementById('decision-outcome');
        var noteEl = document.getElementById('decision-note');
        var matterEl = document.getElementById('decision-received-matter-id');
        var outcome = outcomeEl ? String(outcomeEl.value || '') : '';
        var note = noteEl ? String(noteEl.value || '') : '';
        var matterId = matterEl ? String(matterEl.value || '') : '';
        var outcomeErr = document.querySelector('.decision-outcome-error strong');
        var noteErr = document.querySelector('.decision-note-error strong');

        if (outcomeErr) {
            outcomeErr.textContent = '';
        }
        if (noteErr) {
            noteErr.textContent = '';
        }

        if (!outcome.trim()) {
            if (outcomeErr) {
                outcomeErr.textContent = 'Please select an outcome.';
            }
            return;
        }
        if (!note.trim()) {
            if (noteErr) {
                noteErr.textContent = 'Please enter a note.';
            }
            return;
        }
        if (!matterId) {
            alert('Error: Matter ID not found');
            return;
        }

        var btn = submitBtn;
        var orig = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = crmI('fas fa-spinner fa-spin') + ' Processing...';
        }
        $('#decision-received-modal').modal('hide');

        var activeTab = getActiveClientDetailTab();
        var payload = {
            matter_id: matterId,
            decision_outcome: outcome,
            decision_note: note
        };
        if (activeTab === 'client_portal') {
            payload.source = 'client_portal';
        }

        fetch(urls.updateNextStage, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'Accept': 'application/json'
            },
            body: JSON.stringify(payload)
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = orig;
            }
            if (data && data.status) {
                var successMessage = data.message || 'Matter has been successfully moved to the next stage.';
                if (activeTab === 'client_portal') {
                    onClientPortalStageUpdateSuccess(successMessage);
                } else {
                    onWorkflowTabSuccess(successMessage);
                }
            } else {
                alert((data && data.message) ? data.message : 'Failed to move to next stage.');
                $('#decision-received-modal').modal('show');
            }
        })
        .catch(function(err) {
            console.error(err);
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = orig;
            }
            alert('An error occurred.');
            $('#decision-received-modal').modal('show');
        });
    }

    /**
     * Confirm copy for Advance. Names the next stage when known so staff
     * do not click through Lodged → Immi Request (and similar) blindly.
     * Falls back to the legacy generic message when the name is missing.
     */
    function workflowAdvanceConfirmMessage(nextStageName) {
        var name = (nextStageName || '').trim();
        if (!name) {
            return 'Are you sure you want to proceed to the next stage?';
        }

        return 'Are you sure you want to move to "' + name + '"?';
    }

    function bindWorkflowTabHandlers() {
        if (initialized) {
            return;
        }
        initialized = true;

        document.addEventListener('click', function(e) {
            var decisionSubmit = e.target.closest('#decision-received-submit');
            if (decisionSubmit) {
                e.preventDefault();
                e.stopImmediatePropagation();
                submitDecisionReceivedForm(decisionSubmit);
                return;
            }

            var clientPortalNextBtn = e.target.closest('#proceed-to-next-stage, #client-portal-activities-proceed-to-next-stage, #client_portal-tab .js-workflow-advance-btn');
            if (clientPortalNextBtn) {
                e.preventDefault();
                e.stopImmediatePropagation();

                if (clientPortalNextBtn.disabled) {
                    return;
                }

                var cpMatterId = clientPortalNextBtn.getAttribute('data-matter-id');
                var cpNextStageName = (clientPortalNextBtn.getAttribute('data-next-stage-name') || '').trim();
                if (!cpMatterId) {
                    alert('Error: Matter ID not found');
                    return;
                }

                var portalScope = document.getElementById('client_portal-tab');
                if (portalScope && isWorkflowChecklistInteractive(portalScope) && hasOutstandingRequiredInScope(portalScope)) {
                    alert('Complete all required checklist items before advancing to the next stage.');
                    return;
                }

                if (!confirm(workflowAdvanceConfirmMessage(cpNextStageName))) return;
                proceedWorkflowTabAfterFileNote(cpMatterId, cpNextStageName, clientPortalNextBtn, portalScope);
                return;
            }

            var nextBtn = e.target.closest('#workflow-tab-proceed-to-next-stage, #workflow-tab-proceed-to-next-stage-header, #workflow-tab .js-workflow-advance-btn');
            if (nextBtn) {
                e.preventDefault();
                if (nextBtn.disabled) {
                    return;
                }
                var matterId = nextBtn.getAttribute('data-matter-id');
                var nextStageName = (nextBtn.getAttribute('data-next-stage-name') || '').trim();
                if (!matterId) {
                    alert('Error: Matter ID not found');
                    return;
                }

                var workflowTab = document.getElementById('workflow-tab');
                if (workflowTab && isWorkflowChecklistInteractive(workflowTab) && hasOutstandingRequiredInScope(workflowTab)) {
                    alert('Complete all required checklist items before advancing to the next stage.');
                    return;
                }

                if (!confirm(workflowAdvanceConfirmMessage(nextStageName))) return;
                proceedWorkflowTabAfterFileNote(matterId, nextStageName, nextBtn, workflowTab);
                return;
            }

            var prevBtn = e.target.closest('#workflow-tab-back-to-previous-stage, #back-to-previous-stage');
            if (prevBtn) {
                e.preventDefault();
                e.stopImmediatePropagation();
                handleBackToPreviousStage(prevBtn);
                return;
            }

            var changeWorkflowBtn = e.target.closest('#workflow-tab-change-workflow');
            if (changeWorkflowBtn) {
                e.preventDefault();
                var matterIdCw = changeWorkflowBtn.getAttribute('data-matter-id');
                var currentWorkflowId = changeWorkflowBtn.getAttribute('data-current-workflow-id');
                if (!matterIdCw) {
                    alert('Error: Matter ID not found');
                    return;
                }
                ensureWorkflowClientDetailModal('change-workflow-modal')
                    .then(function() {
                        var matterInput = document.getElementById('change-workflow-matter-id');
                        if (!matterInput) {
                            alert('Change workflow form is not available. Please refresh the page.');
                            return;
                        }
                        matterInput.value = matterIdCw;
                        var select = document.getElementById('change-workflow-select');
                        if (select && currentWorkflowId) {
                            select.value = currentWorkflowId;
                        }
                        $('#change-workflow-modal').modal('show');
                    })
                    .catch(function(err) {
                        alert(workflowModalLoadErrorMessage(err));
                    });
                return;
            }

            var discontinueBtn = e.target.closest('#workflow-tab-discontinue');
            if (discontinueBtn) {
                e.preventDefault();
                var matterIdDisc = discontinueBtn.getAttribute('data-matter-id');
                if (!matterIdDisc) {
                    alert('Error: Matter ID not found');
                    return;
                }
                ensureWorkflowClientDetailModal('discontinue-matter-modal')
                    .then(function() {
                        var matterInput = document.getElementById('discontinue-matter-id');
                        var reasonInput = document.getElementById('discontinue-reason');
                        var notesInput = document.getElementById('discontinue-notes');
                        if (!matterInput || !reasonInput || !notesInput) {
                            alert('Discontinue form is not available. Please refresh the page.');
                            return;
                        }
                        matterInput.value = matterIdDisc;
                        reasonInput.value = '';
                        notesInput.value = '';
                        var discErr = document.querySelector('.discontinue-reason-error strong');
                        if (discErr) {
                            discErr.textContent = '';
                        }
                        $('#discontinue-matter-modal').modal('show');
                    })
                    .catch(function(err) {
                        alert(workflowModalLoadErrorMessage(err));
                    });
                return;
            }

            var setDeadlineBtn = e.target.closest('#workflow-set-deadline');
            if (setDeadlineBtn) {
                e.preventDefault();
                var matterIdDl = setDeadlineBtn.getAttribute('data-matter-id');
                if (!matterIdDl) {
                    alert('Error: Matter ID not found');
                    return;
                }

                ensureWorkflowClientDetailModal('workflow-set-deadline-modal')
                    .then(function() {
                        var matterIdInput = document.getElementById('workflow-set-deadline-matter-id');
                        var dateInput = document.getElementById('workflow-set-deadline-date');
                        var clearBtn = document.getElementById('workflow-set-deadline-clear');
                        var errEl = document.querySelector('.workflow-set-deadline-error strong');
                        if (!matterIdInput || !dateInput) {
                            alert('Set deadline form is not available. Please refresh the page.');
                            return;
                        }

                        var currentDeadline = setDeadlineBtn.getAttribute('data-current-deadline') || '';
                        matterIdInput.value = matterIdDl;
                        dateInput.value = currentDeadline;
                        if (errEl) {
                            errEl.textContent = '';
                        }
                        if (clearBtn) {
                            clearBtn.style.display = currentDeadline ? '' : 'none';
                        }
                        $('#workflow-set-deadline-modal').modal('show');
                    })
                    .catch(function(err) {
                        alert(workflowModalLoadErrorMessage(err));
                    });
                return;
            }

            var setDeadlineSubmit = e.target.closest('#workflow-set-deadline-submit');
            if (setDeadlineSubmit) {
                e.preventDefault();
                var matterIdSave = document.getElementById('workflow-set-deadline-matter-id')?.value;
                var deadlineVal = document.getElementById('workflow-set-deadline-date')?.value;
                var deadlineErr = document.querySelector('.workflow-set-deadline-error strong');
                if (deadlineErr) deadlineErr.textContent = '';

                if (!matterIdSave) {
                    alert('Error: Matter ID not found');
                    return;
                }
                if (!deadlineVal) {
                    if (deadlineErr) deadlineErr.textContent = 'Please select a date.';
                    return;
                }

                var origDl = setDeadlineSubmit.innerHTML;
                setDeadlineSubmit.disabled = true;
                setDeadlineSubmit.innerHTML = crmI('fas fa-spinner fa-spin');
                saveMatterDeadline(matterIdSave, true, deadlineVal, function(success) {
                    setDeadlineSubmit.disabled = false;
                    setDeadlineSubmit.innerHTML = origDl;
                    if (!success && deadlineErr) {
                        deadlineErr.textContent = 'Failed to save deadline.';
                    }
                });
                return;
            }

            var setDeadlineClear = e.target.closest('#workflow-set-deadline-clear');
            if (setDeadlineClear) {
                e.preventDefault();
                var matterIdClear = document.getElementById('workflow-set-deadline-matter-id')?.value;
                if (!matterIdClear) {
                    alert('Error: Matter ID not found');
                    return;
                }
                if (!confirm('Clear the deadline for this matter?')) {
                    return;
                }

                var origClear = setDeadlineClear.innerHTML;
                setDeadlineClear.disabled = true;
                setDeadlineClear.innerHTML = crmI('fas fa-spinner fa-spin');
                saveMatterDeadline(matterIdClear, false, null, function(success) {
                    setDeadlineClear.disabled = false;
                    setDeadlineClear.innerHTML = origClear;
                    if (!success) {
                        alert('Failed to clear deadline.');
                    }
                });
                return;
            }

            var reopenBtn = e.target.closest('.matter-detail-reopen-btn');
            if (reopenBtn) {
                e.preventDefault();
                var matterIdReopen = reopenBtn.getAttribute('data-matter-id');
                if (!matterIdReopen) return;
                if (!confirm('Reopen this matter? It will be moved back to active matters.')) return;

                reopenBtn.disabled = true;
                var origReopen = reopenBtn.innerHTML;
                reopenBtn.innerHTML = crmI('fas fa-spinner fa-spin') + ' Reopening...';

                var urlsReopen = workflowUrls();
                fetch(urlsReopen.reopen, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken(),
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({
                        matter_id: matterIdReopen,
                        current_tab: getActiveTabId()
                    })
                })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (data.status) {
                        if (getActiveTabId() === 'workflow') {
                            onWorkflowTabSuccess(null);
                        } else {
                            window.location.reload();
                        }
                    } else {
                        alert(data.message || 'Failed to reopen matter.');
                        reopenBtn.disabled = false;
                        reopenBtn.innerHTML = origReopen;
                    }
                })
                .catch(function() {
                    alert('An error occurred. Please try again.');
                    reopenBtn.disabled = false;
                    reopenBtn.innerHTML = origReopen;
                });
                return;
            }

            var changeWorkflowSubmit = e.target.closest('#change-workflow-submit');
            if (changeWorkflowSubmit) {
                e.preventDefault();
                var matterIdSubmit = document.getElementById('change-workflow-matter-id')?.value;
                var workflowId = document.getElementById('change-workflow-select')?.value;
                if (!matterIdSubmit || !workflowId) {
                    alert('Please select a workflow.');
                    return;
                }

                var urlsCw = workflowUrls();
                var origCw = changeWorkflowSubmit.innerHTML;
                changeWorkflowSubmit.disabled = true;
                changeWorkflowSubmit.innerHTML = crmI('fas fa-spinner fa-spin') + ' Processing...';

                fetch(urlsCw.changeWorkflow, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken(),
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({ matter_id: matterIdSubmit, workflow_id: workflowId })
                })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    changeWorkflowSubmit.disabled = false;
                    changeWorkflowSubmit.innerHTML = origCw;
                    if (data.status) {
                        $('#change-workflow-modal').modal('hide');
                        onWorkflowTabSuccess(data.message || 'Workflow changed successfully.');
                    } else {
                        alert(data.message || 'Failed to change workflow.');
                    }
                })
                .catch(function(err) {
                    console.error(err);
                    changeWorkflowSubmit.disabled = false;
                    changeWorkflowSubmit.innerHTML = origCw;
                    alert('An error occurred.');
                });
                return;
            }

            var discontinueSubmit = e.target.closest('#discontinue-matter-submit');
            if (discontinueSubmit) {
                e.preventDefault();
                var reasonSelect = document.getElementById('discontinue-reason');
                var reason = reasonSelect ? reasonSelect.value : '';
                var matterIdDiscSubmit = document.getElementById('discontinue-matter-id')?.value;
                var notes = document.getElementById('discontinue-notes')?.value || '';
                var errEl = document.querySelector('.discontinue-reason-error strong');

                if (!reason || reason.trim() === '') {
                    if (errEl) errEl.textContent = 'Please select a reason for discontinuing.';
                    return;
                }
                if (errEl) errEl.textContent = '';

                var origDisc = discontinueSubmit.innerHTML;
                discontinueSubmit.disabled = true;
                discontinueSubmit.innerHTML = crmI('fas fa-spinner fa-spin') + ' Processing...';

                var urlsDisc = workflowUrls();
                fetch(urlsDisc.discontinue, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken(),
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({
                        matter_id: matterIdDiscSubmit,
                        discontinue_reason: reason,
                        discontinue_notes: notes,
                        current_tab: getActiveTabId() || 'personaldetails'
                    })
                })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    discontinueSubmit.disabled = false;
                    discontinueSubmit.innerHTML = origDisc;
                    if (data.status) {
                        $('#discontinue-matter-modal').modal('hide');
                        alert(data.message || 'Matter has been discontinued.');
                        var clientEncodeId = window.ClientDetailConfig ? window.ClientDetailConfig.encodeId : null;
                        if (data.redirect_url) {
                            window.location.href = data.redirect_url;
                        } else if (clientEncodeId) {
                            window.location.href = '/clients/detail/' + clientEncodeId;
                        } else {
                            window.location.reload();
                        }
                    } else {
                        alert(data.message || 'Failed to discontinue matter.');
                    }
                })
                .catch(function(err) {
                    console.error(err);
                    discontinueSubmit.disabled = false;
                    discontinueSubmit.innerHTML = origDisc;
                    alert('An error occurred.');
                });
            }
        });
    }

    window.refreshWorkflowTab = refreshWorkflowTab;
    window.refreshClientPortalTab = refreshClientPortalTab;
    window.ensureWorkflowTabLoaded = ensureWorkflowTabLoaded;
    window.ensureClientPortalTabLoaded = ensureClientPortalTabLoaded;
    window.ensureWorkflowV2StageIcons = refreshWorkflowV2Icons;
    window.handleWorkflowStageUpdateSuccess = onWorkflowTabSuccess;
    window.handleClientPortalStageUpdateSuccess = onClientPortalStageUpdateSuccess;
    window.workflowTabDoProceedToNextStage = doProceedToNextStage;
    window.ensureStageNavBackButtonVisible = ensureStageNavBackButtonVisible;

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function() {
            bindWorkflowTabHandlers();
            bindClientPortalSubTabDelegation();
            ensureStageNavBackButtonVisible();
            initWorkflowV2StageNavigation();
            // After sidebar init may still be pending; retry shortly for deep links.
            bootWorkflowTabIfNeeded();
            setTimeout(bootWorkflowTabIfNeeded, 300);
        });
    } else {
        bindWorkflowTabHandlers();
        bindClientPortalSubTabDelegation();
        ensureStageNavBackButtonVisible();
        initWorkflowV2StageNavigation();
        bootWorkflowTabIfNeeded();
        setTimeout(bootWorkflowTabIfNeeded, 300);
    }
})();
