/**
 * Shared signature-field placement modal.
 * Loaded on client and company detail so Visa Documents / Nomination
 * can open it without the Checklists tab fragment.
 * Requires: jQuery. Uses: crmI (optional)
 */
(function() {
    'use strict';

    if (window.__signaturePlacementUiBound) {
        return;
    }

    function liveJquery() {
        return window.jQuery;
    }

    function showSignatureModal($modal) {
        if (!$modal || !$modal.length) {
            return false;
        }
        var $jq = liveJquery();
        if ($jq && typeof $jq.fn.modal === 'function') {
            $jq($modal.get()).modal('show');
            return true;
        }
        if (typeof $modal.modal === 'function') {
            $modal.modal('show');
            return true;
        }
        if (typeof bootstrap !== 'undefined' && bootstrap.Modal && $modal[0]) {
            bootstrap.Modal.getOrCreateInstance($modal[0]).show();
            return true;
        }
        return false;
    }

    function hideSignatureModal($modal) {
        if (!$modal || !$modal.length) {
            return false;
        }
        var $jq = liveJquery();
        if ($jq && typeof $jq.fn.modal === 'function') {
            $jq($modal.get()).modal('hide');
            return true;
        }
        if (typeof $modal.modal === 'function') {
            $modal.modal('hide');
            return true;
        }
        if (typeof bootstrap !== 'undefined' && bootstrap.Modal && $modal[0]) {
            var instance = bootstrap.Modal.getInstance($modal[0]);
            if (instance) {
                instance.hide();
            }
            return true;
        }
        return false;
    }

    function saveButtonLabel() {
        var icon = (typeof window.crmI === 'function')
            ? window.crmI('fas fa-save', { class: 'mr-1' })
            : '';
        return icon + 'Save Signature Locations';
    }

    function resolveChecklistReloadUrl(resp) {
        if (resp && resp.reload_url) {
            return resp.reload_url;
        }
        var path = window.location.pathname || '';
        if (path.indexOf('/checklists') !== -1) {
            return path;
        }

        return null;
    }

    function navigateToChecklistsAfterSignatureSave(resp) {
        var reloadUrl = resolveChecklistReloadUrl(resp);
        if (reloadUrl) {
            window.location.href = reloadUrl;
            return;
        }
        localStorage.setItem('activeTab', 'checklists');
        location.reload();
    }

    function resolvePlacementSource(resp) {
        if (resp && resp.source) {
            return resp.source;
        }
        var fromModal = $('#signaturePlacementModal').data('placementSource');
        if (fromModal) {
            return fromModal;
        }
        return $('#signaturePlacementModal').data('lastSaveSource') || null;
    }

    var sigState = {
        documentId: null,
        pdfPages: 1,
        pagesDimensions: {},
        pdfWidthMM: 210,
        pdfHeightMM: 297,
        currentPage: 1,
        signatureFields: [],
        selectedFieldIndex: -1,
        isDragging: false,
        dragFieldIndex: -1,
        dragOffsetX: 0,
        dragOffsetY: 0,
        checklistAgreement: false,
        defaultSigner: null,
        people: []
    };
    var sigClientSearchTimer = null;
    var sigClientSearchXhr = null;
    var sigClientSearchHits = [];

    function escapeSigText(value) {
        return String(value || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function sigClientSearchUrl() {
        var config = window.ClientDetailConfig;
        if (config && config.urls && config.urls.getRecipients) {
            return config.urls.getRecipients;
        }
        return '/clients/get-recipients';
    }

    function hideSigClientSearchResults() {
        var $ = liveJquery();
        if (!$) {
            return;
        }
        sigClientSearchHits = [];
        $('#sig-client-search-results').hide().empty();
    }

    function renderSigClientSearchResults(clients) {
        var $ = liveJquery();
        var $list = $('#sig-client-search-results');
        sigClientSearchHits = clients;
        if (!clients.length) {
            $list.html('<div class="small px-2 py-1" style="color:#6b7280;">No clients found. Type the name and email below.</div>').show();
            return;
        }
        var html = '';
        clients.forEach(function(client, index) {
            var label = escapeSigText(client.name || client.email);
            if (client.name && client.email) {
                label += ' (' + escapeSigText(client.email) + ')';
            }
            html += '<button type="button" class="sig-client-search-pick" data-index="' + index + '">' + label + '</button>';
        });
        $list.html(html).show();
    }

    function searchSigClients(query) {
        var $ = liveJquery();
        if (!$ || !query) {
            return;
        }
        if (sigClientSearchXhr && sigClientSearchXhr.abort) {
            sigClientSearchXhr.abort();
        }
        sigClientSearchXhr = $.ajax({
            url: sigClientSearchUrl(),
            method: 'GET',
            dataType: 'json',
            data: { q: query },
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        }).done(function(data) {
            if (String($('#sig-client-search').val() || '').trim() !== query) {
                return;
            }
            var items = (data && data.items) ? data.items : [];
            var clients = [];
            var i;
            for (i = 0; i < items.length && clients.length < 8; i++) {
                var item = items[i] || {};
                if (String(item.status || '').toLowerCase() !== 'client') {
                    continue;
                }
                var name = String(item.name || '').trim();
                var email = String(item.email || '').trim();
                if (!name && !email) {
                    continue;
                }
                clients.push({ name: name, email: email });
            }
            renderSigClientSearchResults(clients);
        }).fail(function(xhr, textStatus) {
            if (textStatus === 'abort' || (xhr && xhr.statusText === 'abort')) {
                return;
            }
            if (String($('#sig-client-search').val() || '').trim() !== query) {
                return;
            }
            sigClientSearchHits = [];
            $('#sig-client-search-results').html('<div class="small px-2 py-1" style="color:#6b7280;">Search failed. Type the name and email below.</div>').show();
        });
    }

    function showChecklistPeople() {
        return sigState.checklistAgreement && sigState.defaultSigner && sigState.signatureFields.length >= 2 && sigState.people.length > 0;
    }

    function ensurePersonIndexes() {
        if (!showChecklistPeople()) {
            return;
        }
        sigState.signatureFields.forEach(function(field) {
            if (typeof field.personIndex !== 'number' || !sigState.people[field.personIndex]) {
                field.personIndex = 0;
            }
        });
    }

    function renderPeoplePanel() {
        var $ = liveJquery();
        var $panel = $('#sig-people-panel');
        if (!$panel.length) {
            return;
        }
        if (!showChecklistPeople()) {
            $panel.hide();
            hideSigClientSearchResults();
            return;
        }
        var html = '';
        sigState.people.forEach(function(person, index) {
            html += '<div class="d-flex justify-content-between align-items-center mb-1">';
            html += '<span class="small">' + escapeSigText(person.name) + ' (' + escapeSigText(person.email) + ')</span>';
            if (!person.locked) {
                html += '<button type="button" class="btn btn-link btn-sm text-danger p-0 sig-remove-person" data-index="' + index + '">Remove</button>';
            }
            html += '</div>';
        });
        $('#sig-people-list').html(html);
        $panel.show();
    }

    function checklistSignerPayload() {
        if (!showChecklistPeople()) {
            return {};
        }
        var usesAnotherPerson = sigState.signatureFields.some(function(field) {
            return (field.personIndex || 0) > 0;
        });
        if (!usesAnotherPerson) {
            return {};
        }
        var used = {};
        sigState.signatureFields.forEach(function(field) {
            used[field.personIndex || 0] = true;
        });
        var usedKeys = Object.keys(used).map(function(key) {
            return parseInt(key, 10);
        }).sort(function(a, b) {
            return a - b;
        });
        if (usedKeys.length < 2) {
            return { error: 'Choose more than one person, or set every box back to the client.' };
        }
        var signers = [];
        var remap = {};
        var missing = false;
        usedKeys.forEach(function(oldIndex) {
            var person = sigState.people[oldIndex];
            if (!person || !String(person.name || '').trim() || !String(person.email || '').trim()) {
                missing = true;
                return;
            }
            remap[oldIndex] = signers.length;
            signers.push({
                name: String(person.name).trim(),
                email: String(person.email).trim()
            });
        });
        if (missing || signers.length < 2) {
            return { error: 'Each person needs a name and email.' };
        }
        var indexes = sigState.signatureFields.map(function(field) {
            return remap[field.personIndex || 0];
        });
        if (indexes.some(function(index) { return typeof index !== 'number'; })) {
            return { error: 'Assign every signature box to a person.' };
        }
        return { signers: signers, indexes: indexes };
    }

    function openSignaturePlacementModal(docId) {
        var $ = liveJquery();
        if (!$ || !docId) {
            return;
        }
        if (!$('#signaturePlacementModal').length) {
            return;
        }
        sigState.documentId = docId;
        sigState.signatureFields = [];
        sigState.currentPage = 1;
        sigState.selectedFieldIndex = -1;
        sigState.checklistAgreement = false;
        sigState.defaultSigner = null;
        sigState.people = [];
        $('#sig-people-panel').hide();
        $('#sig-person-name').val('');
        $('#sig-person-email').val('');
        $('#sig-client-search').val('');
        hideSigClientSearchResults();
        $('#signaturePlacementModal').removeData('lastSaveSource');
        $('#signaturePlacementModal').removeData('skipReloadOnHide');
        showSignatureModal($('#signaturePlacementModal'));
        $('#signature-placement-loading').show();
        $('#signature-placement-content').hide();
        $('#signature-placement-error').hide();

        $.ajax({
            url: '/documents/' + docId + '/signature-placement-data',
            method: 'GET',
            headers: { 'Accept': 'application/json' }
        }).done(function(data) {
            if (!data.success) {
                $('#signature-placement-loading').hide();
                $('#signature-placement-error').text(data.message || 'Failed to load document.').show();
                return;
            }
            sigState.pdfPages = data.pdfPages || 1;
            sigState.pagesDimensions = data.pagesDimensions || {};
            sigState.pdfWidthMM = data.pdfWidthMM || 210;
            sigState.pdfHeightMM = data.pdfHeightMM || 297;
            sigState.checklistAgreement = data.checklistAgreement === true;
            sigState.defaultSigner = data.defaultSigner || null;
            sigState.people = (sigState.checklistAgreement && sigState.defaultSigner)
                ? [{
                    name: sigState.defaultSigner.name || '',
                    email: sigState.defaultSigner.email || '',
                    locked: true
                }]
                : [];
            sigState.signatureFields = (data.existingFields || []).map(function(f, i) {
                var toDecimal = function(v) { return (v > 1 ? v / 100 : v) || 0; };
                return {
                    id: Date.now() + i,
                    page_number: f.page_number,
                    x_percent: toDecimal(f.x_percent),
                    y_percent: toDecimal(f.y_percent),
                    w_percent: Math.max(0.05, toDecimal(f.w_percent)),
                    h_percent: Math.max(0.03, toDecimal(f.h_percent))
                };
            });

            $('#signature-placement-loading').hide();
            $('#signature-placement-content').show();
            $('#sig-preview-image').attr('src', '/debug-pdf-page/' + docId + '/1');
            if (sigState.pdfPages > 1) {
                $('#signature-page-nav').show();
                $('#sig-prev-page').prop('disabled', true);
                $('#sig-next-page').prop('disabled', sigState.pdfPages <= 1);
            } else {
                $('#signature-page-nav').hide();
            }
            sigState.currentPage = 1;
            updateSigPageInfo();
            updateSigForm();
            updateSigPreview();
            bindSigEvents();
        }).fail(function(xhr) {
            $('#signature-placement-loading').hide();
            var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Failed to load document.';
            $('#signature-placement-error').text(msg).show();
        });
    }

    function updateSigPageInfo() {
        var $ = liveJquery();
        $('#sig-page-info').text('Page ' + sigState.currentPage + ' of ' + sigState.pdfPages);
        $('#sig-prev-page').prop('disabled', sigState.currentPage <= 1);
        $('#sig-next-page').prop('disabled', sigState.currentPage >= sigState.pdfPages);
    }

    function getSigDisplayDims() {
        var $ = liveJquery();
        var $img = $('#sig-preview-image');
        return { width: $img.length ? $img[0].clientWidth : 0, height: $img.length ? $img[0].clientHeight : 0 };
    }

    function sigSwitchPage(p) {
        var $ = liveJquery();
        if (p < 1 || p > sigState.pdfPages) {
            return;
        }
        sigState.currentPage = p;
        $('#sig-preview-image').attr('src', '/debug-pdf-page/' + sigState.documentId + '/' + p);
        updateSigPageInfo();
        updateSigPreview();
    }

    function sigAddField(page, x, y) {
        var dims = getSigDisplayDims();
        var w = 150, h = 75;
        var xP = dims.width ? x / dims.width : 0;
        var yP = dims.height ? y / dims.height : 0;
        var wP = dims.width ? w / dims.width : 0.2;
        var hP = dims.height ? h / dims.height : 0.1;
        var field = {
            id: Date.now(),
            page_number: page,
            x_percent: xP,
            y_percent: yP,
            w_percent: wP,
            h_percent: hP
        };
        if (sigState.people.length) {
            field.personIndex = 0;
        }
        sigState.signatureFields.push(field);
        updateSigForm();
        updateSigPreview();
        sigState.selectedFieldIndex = sigState.signatureFields.length - 1;
    }

    function updateSigForm() {
        var $ = liveJquery();
        ensurePersonIndexes();
        renderPeoplePanel();
        var showPeople = showChecklistPeople();
        var html = '';
        sigState.signatureFields.forEach(function(f, i) {
            var rowClass = 'd-flex justify-content-between align-items-center mb-2 p-2 border rounded sig-field-row';
            if (i === sigState.selectedFieldIndex) {
                rowClass += ' sig-field-row-selected';
            }
            var editBtnClass = (i === sigState.selectedFieldIndex)
                ? 'btn btn-primary btn-sm sig-edit-field mr-1'
                : 'btn btn-outline-secondary btn-sm sig-edit-field mr-1';
            html += '<div class="' + rowClass + '" data-index="' + i + '">';
            if (showPeople) {
                html += '<div class="flex-grow-1 mr-2">';
                html += '<span class="small">Signature ' + (i + 1) + ' (Pg ' + f.page_number + ')</span>';
                html += '<select class="form-control form-control-sm mt-1 sig-person-select" data-index="' + i + '">';
                sigState.people.forEach(function(person, personIndex) {
                    html += '<option value="' + personIndex + '"' + (f.personIndex === personIndex ? ' selected' : '') + '>' + escapeSigText(person.name) + '</option>';
                });
                html += '</select></div>';
            } else {
                html += '<span class="small">Signature ' + (i + 1) + ' (Pg ' + f.page_number + ')</span>';
            }
            html += '<div><button type="button" class="' + editBtnClass + '" data-index="' + i + '">Edit</button>';
            html += '<button type="button" class="btn btn-outline-danger btn-sm sig-delete-field" data-index="' + i + '">Delete</button></div></div>';
        });
        $('#sig-fields-container').html(html || '<small class="text-muted">No fields. Click on the document or Add Signature Field.</small>');
    }

    function updateSigPreview() {
        var $ = liveJquery();
        var $container = $('#sig-fields-preview');
        $container.empty();
        var dims = getSigDisplayDims();
        sigState.signatureFields.forEach(function(f, i) {
            if (f.page_number !== sigState.currentPage) {
                return;
            }
            var previewClass = 'sig-field-preview';
            if (i === sigState.selectedFieldIndex) {
                previewClass += ' sig-field-preview-selected';
            }
            var $el = $('<div class="' + previewClass + '" data-index="' + i + '"></div>');
            $el.css({
                left: (f.x_percent * dims.width) + 'px',
                top: (f.y_percent * dims.height) + 'px',
                width: (f.w_percent * dims.width) + 'px',
                height: (f.h_percent * dims.height) + 'px'
            });
            var label = 'Signature ' + (i + 1);
            if (showChecklistPeople() && sigState.people[f.personIndex]) {
                label += ' · ' + sigState.people[f.personIndex].name;
            }
            $el.html('<span class="sig-field-label">' + escapeSigText(label) + '</span>');
            $container.append($el);
        });
    }

    function bindSigEvents() {
        var $ = liveJquery();
        $('#sig-preview-container').off('click.sig').on('click.sig', function(e) {
            if ($(e.target).is('#sig-preview-image')) {
                var rect = e.target.getBoundingClientRect();
                sigAddField(sigState.currentPage, e.clientX - rect.left, e.clientY - rect.top);
            }
        });
        $('#sig-add-field').off('click.sig').on('click.sig', function() {
            var dims = getSigDisplayDims();
            sigAddField(sigState.currentPage, dims.width / 2, dims.height / 2);
        });
        $('#sig-add-person').off('click.sig').on('click.sig', function() {
            if (!sigState.checklistAgreement || !sigState.defaultSigner) {
                return;
            }
            var name = String($('#sig-person-name').val() || '').trim();
            var email = String($('#sig-person-email').val() || '').trim();
            if (name.length < 2) {
                alert('Enter the person\'s name.');
                return;
            }
            if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                alert('Enter a valid email address.');
                return;
            }
            var emailKey = email.toLowerCase();
            var duplicate = sigState.people.some(function(person) {
                return String(person.email || '').trim().toLowerCase() === emailKey;
            });
            if (duplicate) {
                alert('That email is already added.');
                return;
            }
            sigState.people.push({ name: name, email: email, locked: false });
            $('#sig-person-name').val('');
            $('#sig-person-email').val('');
            $('#sig-client-search').val('');
            hideSigClientSearchResults();
            updateSigForm();
            updateSigPreview();
        });
        $('#sig-client-search').off('input.sig').on('input.sig', function() {
            var query = String($(this).val() || '').trim();
            if (sigClientSearchTimer) {
                clearTimeout(sigClientSearchTimer);
                sigClientSearchTimer = null;
            }
            if (query.length < 2) {
                if (sigClientSearchXhr && sigClientSearchXhr.abort) {
                    sigClientSearchXhr.abort();
                }
                hideSigClientSearchResults();
                return;
            }
            sigClientSearchTimer = setTimeout(function() {
                searchSigClients(query);
            }, 300);
        });
        $(document).off('click.sig', '.sig-client-search-pick').on('click.sig', '.sig-client-search-pick', function(e) {
            e.preventDefault();
            var index = parseInt($(this).attr('data-index'), 10);
            var picked = sigClientSearchHits[index];
            if (!picked) {
                return;
            }
            if (picked.name) {
                $('#sig-person-name').val(picked.name);
            }
            if (picked.email) {
                $('#sig-person-email').val(picked.email);
            }
            $('#sig-client-search').val('');
            hideSigClientSearchResults();
        });
        $(document).off('click.sig', '.sig-remove-person').on('click.sig', '.sig-remove-person', function(e) {
            e.preventDefault();
            var removed = parseInt($(this).data('index'), 10);
            if (isNaN(removed) || removed <= 0 || !sigState.people[removed] || sigState.people[removed].locked) {
                return;
            }
            sigState.people.splice(removed, 1);
            sigState.signatureFields.forEach(function(field) {
                if (field.personIndex === removed) {
                    field.personIndex = 0;
                } else if (typeof field.personIndex === 'number' && field.personIndex > removed) {
                    field.personIndex -= 1;
                }
            });
            updateSigForm();
            updateSigPreview();
        });
        $(document).off('change.sig', '.sig-person-select').on('change.sig', '.sig-person-select', function() {
            var i = parseInt($(this).data('index'), 10);
            var personIndex = parseInt($(this).val(), 10);
            if (!isNaN(i) && sigState.signatureFields[i] && !isNaN(personIndex)) {
                sigState.signatureFields[i].personIndex = personIndex;
                updateSigPreview();
            }
        });
        $('#sig-prev-page').off('click.sig').on('click.sig', function() { sigSwitchPage(sigState.currentPage - 1); });
        $('#sig-next-page').off('click.sig').on('click.sig', function() { sigSwitchPage(sigState.currentPage + 1); });
        $(document).off('click.sig', '.sig-delete-field').on('click.sig', '.sig-delete-field', function(e) {
            e.preventDefault();
            var i = parseInt($(this).data('index'));
            if (!isNaN(i) && confirm('Delete this signature field?')) {
                sigState.signatureFields.splice(i, 1);
                sigState.selectedFieldIndex = -1;
                updateSigForm();
                updateSigPreview();
            }
        });
        $(document).off('click.sig', '.sig-edit-field').on('click.sig', '.sig-edit-field', function(e) {
            e.preventDefault();
            var i = parseInt($(this).data('index'));
            if (!isNaN(i) && sigState.signatureFields[i]) {
                sigState.selectedFieldIndex = i;
                if (sigState.signatureFields[i].page_number !== sigState.currentPage) {
                    sigSwitchPage(sigState.signatureFields[i].page_number);
                }
                updateSigForm();
                updateSigPreview();
            }
        });
        $('#sig-preview-image').off('load.sig').on('load.sig', function() { updateSigPreview(); });

        function getSigPointerCoords(e) {
            var clientX = e.clientX, clientY = e.clientY, offsetX = e.offsetX, offsetY = e.offsetY;
            if (e.originalEvent && e.originalEvent.touches && e.originalEvent.touches.length) {
                var t = e.originalEvent.touches[0];
                clientX = t.clientX;
                clientY = t.clientY;
                var target = e.target;
                var tr = target.getBoundingClientRect();
                offsetX = t.clientX - tr.left;
                offsetY = t.clientY - tr.top;
            }
            return { clientX: clientX, clientY: clientY, offsetX: offsetX, offsetY: offsetY };
        }
        $(document).off('mousedown.sig touchstart.sig', '.sig-field-preview').on('mousedown.sig touchstart.sig', '.sig-field-preview', function(e) {
            e.preventDefault();
            var coords = (e.type === 'touchstart')
                ? getSigPointerCoords(e)
                : { clientX: e.clientX, clientY: e.clientY, offsetX: e.offsetX, offsetY: e.offsetY };
            var i = parseInt($(this).data('index'));
            if (isNaN(i) || !sigState.signatureFields[i]) {
                return;
            }
            sigState.isDragging = true;
            sigState.dragFieldIndex = i;
            sigState.dragOffsetX = coords.offsetX;
            sigState.dragOffsetY = coords.offsetY;
            $(this).addClass('dragging');
        });
        $(document).off('mousemove.sig touchmove.sig').on('mousemove.sig touchmove.sig', function(e) {
            if (!sigState.isDragging || sigState.dragFieldIndex < 0) {
                return;
            }
            if (e.type === 'touchmove') {
                e.preventDefault();
            }
            var coords = (e.type === 'touchmove')
                ? getSigPointerCoords(e)
                : { clientX: e.clientX, clientY: e.clientY };
            var f = sigState.signatureFields[sigState.dragFieldIndex];
            if (!f || f.page_number !== sigState.currentPage) {
                return;
            }
            var $img = $('#sig-preview-image');
            if (!$img.length) {
                return;
            }
            var rect = $img[0].getBoundingClientRect();
            var w = rect.width, h = rect.height;
            if (!w || !h) {
                return;
            }
            var localX = coords.clientX - rect.left - sigState.dragOffsetX;
            var localY = coords.clientY - rect.top - sigState.dragOffsetY;
            var maxX = w * (1 - f.w_percent);
            var maxY = h * (1 - f.h_percent);
            localX = Math.max(0, Math.min(localX, maxX));
            localY = Math.max(0, Math.min(localY, maxY));
            f.x_percent = localX / w;
            f.y_percent = localY / h;
            var $el = $('#sig-fields-preview .sig-field-preview[data-index="' + sigState.dragFieldIndex + '"]');
            if ($el.length) {
                $el.css({ left: (f.x_percent * w) + 'px', top: (f.y_percent * h) + 'px' }).addClass('dragging');
            } else {
                updateSigPreview();
                $('#sig-fields-preview .sig-field-preview[data-index="' + sigState.dragFieldIndex + '"]').addClass('dragging');
            }
        });
        $(document).off('mouseup.sig touchend.sig touchcancel.sig').on('mouseup.sig touchend.sig touchcancel.sig', function() {
            if (sigState.isDragging) {
                sigState.isDragging = false;
                sigState.dragFieldIndex = -1;
                $('.sig-field-preview').removeClass('dragging');
            }
        });

        $('#sig-save-btn').off('click.sig').on('click.sig', function() {
            if (sigState.signatureFields.length === 0) {
                alert('Please add at least one signature field.');
                return;
            }
            var signatures = sigState.signatureFields.map(function(f) {
                return {
                    page_number: parseInt(f.page_number, 10),
                    x_percent: parseFloat((f.x_percent * 100).toFixed(2)),
                    y_percent: parseFloat((f.y_percent * 100).toFixed(2)),
                    w_percent: parseFloat((f.w_percent * 100).toFixed(2)),
                    h_percent: parseFloat((f.h_percent * 100).toFixed(2))
                };
            });
            var packedSigners = checklistSignerPayload();
            if (packedSigners.error) {
                alert(packedSigners.error);
                return;
            }
            var $btn = $(this);
            $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm mr-1"></span>Saving...');
            var postData = {
                _method: 'PATCH',
                _token: ($('meta[name="csrf-token"]').attr('content') || $('input[name="_token"]').val()),
                signatures: signatures
            };
            if (packedSigners.signers) {
                postData.signers = packedSigners.signers;
                postData.signer_indexes = packedSigners.indexes;
            }
            $.ajax({
                url: '/documents/' + sigState.documentId,
                method: 'POST',
                contentType: 'application/json',
                data: JSON.stringify(postData),
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            }).done(function(resp) {
                if (resp && resp.source) {
                    $('#signaturePlacementModal').data('lastSaveSource', resp.source);
                } else {
                    $('#signaturePlacementModal').removeData('lastSaveSource');
                }

                var placementSource = resolvePlacementSource(resp);

                if (resp && resp.success && placementSource === 'checklists') {
                    $('#signaturePlacementModal').data('skipReloadOnHide', true);
                    hideSignatureModal($('#signaturePlacementModal'));
                    alert(resp.message || 'Signature fields saved. The signing link is now available in the checklist.');
                    navigateToChecklistsAfterSignatureSave(resp);
                    return;
                }

                if (resp && resp.success && resp.redirect_url) {
                    $('#signaturePlacementModal').data('skipReloadOnHide', true);
                    hideSignatureModal($('#signaturePlacementModal'));
                    alert(resp.message || 'Signature fields saved. The signing link is now available.');
                    window.location.href = resp.redirect_url;
                    return;
                }

                hideSignatureModal($('#signaturePlacementModal'));
                if (resp && resp.success) {
                    alert(resp.message || 'Signature fields saved. The signing link is now available.');
                } else {
                    alert((resp && resp.message) ? resp.message : 'An error occurred.');
                }
            }).fail(function(xhr) {
                var msg = 'Failed to save signature fields.';
                if (xhr.responseJSON) {
                    if (xhr.responseJSON.message) {
                        msg = xhr.responseJSON.message;
                    } else if (xhr.responseJSON.errors) {
                        msg = Object.values(xhr.responseJSON.errors).flat().join(' ');
                    }
                } else if (xhr.status === 419) {
                    msg = 'Session expired. Please refresh the page and try again.';
                } else if (xhr.responseText && xhr.responseText.length < 200) {
                    msg = xhr.responseText;
                }
                alert(msg);
            }).always(function() {
                $btn.prop('disabled', false).html(saveButtonLabel());
            });
        });
    }

    function bindSignaturePlacementUi() {
        var $ = liveJquery();
        if (!$ || window.__signaturePlacementUiBound) {
            return;
        }
        if (!$('#signaturePlacementModal').length) {
            return;
        }

        window.__signaturePlacementUiBound = true;

        $(document).off('click.signaturePlacementUi', '.btn-place-signature-fields')
            .on('click.signaturePlacementUi', '.btn-place-signature-fields', function() {
                openSignaturePlacementModal($(this).data('document-id'));
            });

        $(document).off('openSignaturePlacementModal.signaturePlacementUi')
            .on('openSignaturePlacementModal.signaturePlacementUi', function(e, data) {
                if (data && data.documentId) {
                    if (data.source) {
                        $('#signaturePlacementModal').data('placementSource', data.source);
                    } else {
                        $('#signaturePlacementModal').removeData('placementSource');
                    }
                    openSignaturePlacementModal(data.documentId);
                }
            });

        $('#signaturePlacementModal').off('hidden.bs.modal.signaturePlacementUi')
            .on('hidden.bs.modal.signaturePlacementUi', function() {
                sigState.isDragging = false;
                sigState.dragFieldIndex = -1;
                $('.sig-field-preview').removeClass('dragging');
                $('#sig-preview-image').attr('src', '');

                if ($('#signaturePlacementModal').data('skipReloadOnHide')) {
                    $('#signaturePlacementModal').removeData('skipReloadOnHide');
                    $('#signaturePlacementModal').removeData('lastSaveSource');
                    return;
                }

                var source = $('#signaturePlacementModal').data('lastSaveSource')
                    || $('#signaturePlacementModal').data('placementSource');
                var tab = null;
                if (source === 'visa_documents') {
                    tab = 'visadocuments';
                } else if (source === 'nomination_documents') {
                    tab = 'nominationdocuments';
                } else if (source === 'checklists') {
                    navigateToChecklistsAfterSignatureSave(null);
                    $('#signaturePlacementModal').removeData('lastSaveSource');
                    $('#signaturePlacementModal').removeData('placementSource');
                    return;
                } else if (source) {
                    tab = 'checklists';
                } else {
                    tab = $('.client-nav-button.active').data('tab')
                        || localStorage.getItem('activeTab')
                        || null;
                    if (!tab) {
                        var parts = (window.location.pathname || '').split('/').filter(Boolean);
                        var last = parts.length ? parts[parts.length - 1] : '';
                        if (['visadocuments', 'nominationdocuments', 'checklists', 'personaldocuments'].indexOf(last) !== -1) {
                            tab = last;
                        }
                    }
                    if (!tab) {
                        tab = 'checklists';
                    }
                }
                localStorage.setItem('activeTab', tab);
                $('#signaturePlacementModal').removeData('lastSaveSource');
                $('#signaturePlacementModal').removeData('placementSource');
                location.reload();
            });
    }

    function startSignaturePlacementBoot() {
        if (typeof window.jQuery === 'undefined') {
            return;
        }
        bindSignaturePlacementUi();
    }

    window.openSignaturePlacementModal = openSignaturePlacementModal;

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', startSignaturePlacementBoot);
    } else {
        startSignaturePlacementBoot();
    }
})();
