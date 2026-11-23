{{-- resources/views/settings.blade.php --}}
@extends('layouts.adminLayout')
@section('content')

    <style>
        .module_billing {
            border-radius: 8px;
            color: #fff;
            background-color: #ab00db;
            width: 100%;
            padding: 20px;
            box-shadow: 5px 5px 8px 0px #bbbbbb;
            display: flex;
            align-items: center;
            gap: 10px;
        }
    </style>

    <div class="row justify-content-center">

        {{-- Settings Form --}}
        <div class="col-md-11">
            <div class="card shadow-sm border-0 mt-4">
                <div class="card-header" style="background: linear-gradient(-90deg, #75009673 0%, #CB6CE673 100%)">
                    <h5 class="mb-0" style="color: #750096"><i class="fas fa-cogs me-2"></i> Single Module Billing </h5>
                </div>

                <div class="card-body">
                    <div class="row align-items-center gy-4">
                        <div class="col-md-4">
                            <a href="{{ route('appointment-details') }}">
                                <div class="module_billing">
                                    <i class="fa-solid fa-calendar-check"></i>
                                    <p>Appointment</p>
                                </div>
                            </a>
                        </div>
                        <div class="col-md-4">
                            <a href="{{ route('ipd') }}">
                                <div class="module_billing">
                                    <i class="fa-solid fa-stethoscope"></i>
                                    <p>IPD</p>
                                </div>
                            </a>
                        </div>
                        <div class="col-md-4">
                            <a href="{{ route('pathology.billing.index') }}">
                                <div class="module_billing">
                                    <i class="fa-solid fa-flask"></i>
                                    <p>Pathology</p>
                                </div>
                            </a>
                        </div>
                        <div class="col-md-4">
                            <a href="{{ route('radiology.billing.index') }}">
                                <div class="module_billing">
                                    <i class="fa-solid fa-microscope"></i>
                                    <p>Radiology</p>
                                </div>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-11">
            <div class="card shadow-sm border-0 mt-1">
                <div class="card-header" style="background: linear-gradient(-90deg, #75009673 0%, #CB6CE673 100%)">
                    <h5 class="mb-0" style="color: #750096"><i class="fas fa-cogs me-2"></i> IPD Billing Through IPD ID
                    </h5>
                </div>

                <div class="card-body">
                    <form id="ipdSearchForm">
                        <div class="d-flex gap-3 align-items-center">
                            <div class="col-md-2">
                                <label for="ipd_search" class="form-label">IPD Patient <span class="text-danger">*</span></label>
                            </div>
                            <div class="col-md-6">
                                <div class="autocomplete-container">
                                    <input type="text" id="ipd_search" class="form-control" placeholder="Search by IPD Number, Patient Name, or Phone Number" autocomplete="off" required>
                                    <input type="hidden" id="ipd_id" name="ipd_id">
                                    <div id="ipd_suggestions" class="autocomplete-suggestions"></div>
                                </div>
                                <small class="text-muted">Start typing to see suggestions</small>
                            </div>
                            <div class="col-md-2">
                                <button type="button" id="searchBtn" class="btn btn-primary btn-sm w-100">Search</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Breakup Bill Section (Hidden initially) -->
        <div class="col-md-11" id="breakupBillSection" style="display: none;">
            <div class="card shadow-sm border-0 mt-3">
                <div class="card-header" style="background: linear-gradient(-90deg, #75009673 0%, #CB6CE673 100%)">
                    <div class="d-flex justify-content-between align-items-center">
                        <h5 class="mb-0" style="color: #750096">
                            <i class="fas fa-file-invoice me-2"></i> IPD Bill Breakup
                        </h5>
                        <div>
                            <button type="button" id="exportInvestigationBreakupBtn" class="btn btn-sm btn-outline-success me-2">
                                <i class="fas fa-file-pdf me-1"></i> Pathology + Radiology PDF
                            </button>
                            <button type="button" id="exportEstimateBtn" class="btn btn-sm btn-outline-primary me-2">
                                <i class="fas fa-file-pdf me-1"></i> Export Estimate Bill
                            </button>
                            <button type="button" id="exportApprovalPreviewBtn" class="btn btn-sm btn-outline-secondary me-2" style="display:none;" disabled>
                                <i class="fas fa-eye me-1"></i> Export Approval Bill Preview
                            </button>
                            <button type="button" id="exportApprovalBtn" class="btn btn-sm btn-outline-info me-2" style="display:none;" disabled>
                                <i class="fas fa-file-pdf me-1"></i> Export Approval Bill
                            </button>
                            <button type="button" id="previewFinalBtn" class="btn btn-sm btn-outline-success me-2">
                                <i class="fas fa-file-pdf me-1"></i> Preview Final Bill
                            </button>
                            <button type="button" id="generateFinalBtn" class="btn btn-sm btn-success">
                                <i class="fas fa-check me-1"></i> Generate Final Bill
                            </button>
                            <button type="button" id="reopenDischargeBtn" class="btn btn-sm btn-warning ms-2" style="display:none;">
                                <i class="fas fa-undo me-1"></i> Reopen Discharge
                            </button>
                            <span id="reopenBadge" class="badge bg-warning text-dark ms-2" style="display:none;">Reopened</span>
                        </div>
                    </div>
                </div>
                <div class="card-body" id="breakupBillContent">
                    <!-- Content will be loaded via AJAX -->
                </div>
            </div>
        </div>
    </div>







    <style>
        .autocomplete-container {
            position: relative;
            width: 100%;
        }

        .autocomplete-suggestions {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            background: white;
            border: 1px solid #ddd;
            border-top: none;
            max-height: 200px;
            overflow-y: auto;
            z-index: 1000;
            display: none;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        .autocomplete-suggestion {
            padding: 10px;
            cursor: pointer;
            border-bottom: 1px solid #f0f0f0;
        }

        .autocomplete-suggestion:hover {
            background-color: #f8f9fa;
        }

        .autocomplete-suggestion.highlighted {
            background-color: #e3f2fd;
        }

        .suggestion-name {
            font-weight: 500;
            color: #333;
        }

        .suggestion-details {
            font-size: 0.85em;
            color: #666;
            margin-top: 2px;
        }
    </style>
    
    <script>
        let ipdPatientData = [];
        let currentFocus = -1;

        // Load IPD patients data
        function loadIpdPatients() {
            fetch('{{ route("ipd.billing.search") }}?search=')
                .then(response => response.json())
                .then(data => {
                    if (data && data.data) {
                        ipdPatientData = data.data;
                        console.log('Loaded IPD patients:', ipdPatientData.length);
                    }
                })
                .catch(error => {
                    console.error('Error loading IPD patients:', error);
                });
        }

        // Initialize IPD patient autocomplete
        function initIpdPatientAutocomplete() {
            const searchInput = document.getElementById('ipd_search');
            const hiddenInput = document.getElementById('ipd_id');
            const suggestionsDiv = document.getElementById('ipd_suggestions');

            if (!searchInput || !hiddenInput || !suggestionsDiv) {
                console.error('IPD search elements not found');
                return;
            }

            searchInput.addEventListener('input', function() {
                const searchTerm = this.value.toLowerCase();
                suggestionsDiv.innerHTML = '';
                currentFocus = -1;

                if (!searchTerm) {
                    suggestionsDiv.style.display = 'none';
                    hiddenInput.value = '';
                    return;
                }

                // Filter IPD patients
                const filtered = ipdPatientData.filter(ipd => {
                    const ipdNo = (ipd.ipd_no || '').toLowerCase();
                    const patientName = (ipd.patient_name || '').toLowerCase();
                    const phone = (ipd.phone || '').toLowerCase();
                    return ipdNo.includes(searchTerm) || 
                           patientName.includes(searchTerm) || 
                           phone.includes(searchTerm);
                });

                if (filtered.length > 0) {
                    filtered.forEach(ipd => {
                        const div = document.createElement('div');
                        div.className = 'autocomplete-suggestion';
                        const dischargeBadge = ipd.discharged ? '<span style="color: #28a745; font-weight: bold; margin-left: 5px;">[Discharged]</span>' : '';
                        div.innerHTML = `
                            <div class="suggestion-name">${ipd.ipd_no} - ${ipd.patient_name}${dischargeBadge}</div>
                            <div class="suggestion-details">Phone: ${ipd.phone || 'N/A'}</div>
                        `;
                        div.addEventListener('click', function() {
                            searchInput.value = ipd.ipd_no + ' - ' + ipd.patient_name;
                            hiddenInput.value = ipd.id;
                            suggestionsDiv.style.display = 'none';
                        });
                        suggestionsDiv.appendChild(div);
                    });
                    suggestionsDiv.style.display = 'block';
                } else {
                    suggestionsDiv.style.display = 'none';
                }
            });

            searchInput.addEventListener('keydown', function(e) {
                handleKeyNavigation(e, suggestionsDiv, searchInput, hiddenInput);
            });

            document.addEventListener('click', function(e) {
                if (!e.target.closest('.autocomplete-container')) {
                    suggestionsDiv.style.display = 'none';
                }
            });
        }

        function handleKeyNavigation(e, suggestionsDiv, searchInput, hiddenInput) {
            const suggestions = suggestionsDiv.querySelectorAll('.autocomplete-suggestion');
            if (e.keyCode === 40) { // Down
                currentFocus++;
                updateHighlight(suggestions);
                e.preventDefault();
            } else if (e.keyCode === 38) { // Up
                currentFocus--;
                updateHighlight(suggestions);
                e.preventDefault();
            } else if (e.keyCode === 13) { // Enter
                e.preventDefault();
                if (currentFocus > -1 && suggestions[currentFocus]) {
                    suggestions[currentFocus].click();
                }
            }
        }

        function updateHighlight(suggestions) {
            suggestions.forEach((s, i) => {
                s.classList.remove('highlighted');
                if (i === currentFocus) {
                    s.classList.add('highlighted');
                }
            });
            if (currentFocus >= suggestions.length) currentFocus = 0;
            if (currentFocus < 0) currentFocus = suggestions.length - 1;
        }

        document.addEventListener('DOMContentLoaded', function() {
            // Load IPD patients first
            loadIpdPatients();
            
            // Initialize autocomplete after a short delay to ensure data is loaded
            setTimeout(function() {
                initIpdPatientAutocomplete();
            }, 500);

            // Handle search button click
            document.getElementById('searchBtn').addEventListener('click', function() {
                var ipdId = document.getElementById('ipd_id').value;
                if (!ipdId) {
                    alert('Please select an IPD patient');
                    return;
                }
                loadBreakupBill(ipdId);
            });

            document.getElementById('exportInvestigationBreakupBtn').addEventListener('click', function() {
                const ipdId = requireIpdId();
                if (!ipdId) {
                    return;
                }
                window.open('{{ url("ipd/billing") }}/' + encodeURIComponent(ipdId) + '/export-investigation-breakup', '_blank');
            });

            // Handle export buttons
            document.getElementById('exportEstimateBtn').addEventListener('click', function() {
                if (this.disabled) {
                    return;
                }
                var ipdId = document.getElementById('ipd_id').value;
                if (!ipdId) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Selection Required',
                        text: 'Please select an IPD patient first',
                        confirmButtonColor: '#750096',
                        confirmButtonText: 'OK'
                    });
                    return;
                }
                Swal.fire({
                    icon: 'question',
                    title: 'Choose Estimate Format',
                    text: 'Do you want Brief or Detailed estimate bill?',
                    showCancelButton: true,
                    showDenyButton: true,
                    confirmButtonText: 'Detailed',
                    denyButtonText: 'Brief',
                    cancelButtonText: 'Cancel',
                    confirmButtonColor: '#750096',
                    denyButtonColor: '#0d6efd',
                    reverseButtons: true
                }).then((result) => {
                    if (result.isConfirmed) {
                        promptTemporaryAdmission(ipdId, 'detailed');
                    } else if (result.isDenied) {
                        promptTemporaryAdmission(ipdId, 'brief');
                    }
                });
            });

            function padEstimateTime(n) {
                return String(n).padStart(2, '0');
            }

            // API / bounds value: YYYY-MM-DDTHH:mm
            function formatDateTimeLocal(date) {
                return date.getFullYear()
                    + '-' + padEstimateTime(date.getMonth() + 1)
                    + '-' + padEstimateTime(date.getDate())
                    + 'T' + padEstimateTime(date.getHours())
                    + ':' + padEstimateTime(date.getMinutes());
            }

            // Visible typed value: DD-MM-YYYY HH:mm
            function formatEstimateDisplay(date) {
                return padEstimateTime(date.getDate())
                    + '-' + padEstimateTime(date.getMonth() + 1)
                    + '-' + date.getFullYear()
                    + ' ' + padEstimateTime(date.getHours())
                    + ':' + padEstimateTime(date.getMinutes());
            }

            function localValueToDisplay(localValue) {
                var d = parseEstimateToDate(localValue);
                return d ? formatEstimateDisplay(d) : '';
            }

            function parseAdmissionDate(raw) {
                if (!raw) {
                    return null;
                }
                var normalized = String(raw).trim().replace(' ', 'T');
                var parsed = new Date(normalized);
                if (isNaN(parsed.getTime())) {
                    parsed = new Date(String(raw).replace(/-/g, '/'));
                }
                return isNaN(parsed.getTime()) ? null : parsed;
            }

            /**
             * Parse typed estimate time. Supports:
             * DD-MM-YYYY HH:mm, DD/MM/YYYY HH:mm, YYYY-MM-DDTHH:mm, YYYY-MM-DD HH:mm
             */
            function parseEstimateToDate(raw) {
                if (!raw) {
                    return null;
                }
                var text = String(raw).trim().replace(/\s+/g, ' ');
                if (!text) {
                    return null;
                }

                var dmy = text.match(/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})(?:[ T](\d{1,2}):(\d{2}))?$/);
                if (dmy) {
                    var day = parseInt(dmy[1], 10);
                    var month = parseInt(dmy[2], 10) - 1;
                    var year = parseInt(dmy[3], 10);
                    var hour = dmy[4] !== undefined ? parseInt(dmy[4], 10) : 0;
                    var minute = dmy[5] !== undefined ? parseInt(dmy[5], 10) : 0;
                    var parsedDmy = new Date(year, month, day, hour, minute, 0, 0);
                    if (
                        parsedDmy.getFullYear() === year
                        && parsedDmy.getMonth() === month
                        && parsedDmy.getDate() === day
                        && parsedDmy.getHours() === hour
                        && parsedDmy.getMinutes() === minute
                    ) {
                        return parsedDmy;
                    }
                    return null;
                }

                var ymd = text.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{1,2}):(\d{2}))?$/);
                if (ymd) {
                    var y = parseInt(ymd[1], 10);
                    var m = parseInt(ymd[2], 10) - 1;
                    var d = parseInt(ymd[3], 10);
                    var h = ymd[4] !== undefined ? parseInt(ymd[4], 10) : 0;
                    var min = ymd[5] !== undefined ? parseInt(ymd[5], 10) : 0;
                    var parsedYmd = new Date(y, m, d, h, min, 0, 0);
                    if (
                        parsedYmd.getFullYear() === y
                        && parsedYmd.getMonth() === m
                        && parsedYmd.getDate() === d
                        && parsedYmd.getHours() === h
                        && parsedYmd.getMinutes() === min
                    ) {
                        return parsedYmd;
                    }
                    return null;
                }

                var fallback = parseAdmissionDate(text);
                return fallback;
            }

            function admissionDateTimeForInput(ipdId) {
                var row = ipdPatientData.find(function (ipd) {
                    return String(ipd.id) === String(ipdId);
                });
                if (!row || !row.admission_date) {
                    return null;
                }
                var parsed = parseAdmissionDate(row.admission_date);
                return parsed ? formatDateTimeLocal(parsed) : null;
            }

            // Min = admission time, Max = 11:59 PM of current date.
            // Prefill stays "now"; user may decrease (after admission) or increase up to 23:59 today.
            function endOfTodayLocal() {
                var end = new Date();
                end.setHours(23, 59, 0, 0);
                return formatDateTimeLocal(end);
            }

            function estimateTimeBounds(ipdId) {
                var nowLocal = formatDateTimeLocal(new Date());
                var maxLocal = endOfTodayLocal();
                var admissionLocal = admissionDateTimeForInput(ipdId);
                var min = admissionLocal && admissionLocal <= maxLocal ? admissionLocal : maxLocal;
                return { min: min, max: maxLocal, now: nowLocal };
            }

            function clampEstimateTimeValue(value, ipdId) {
                var bounds = estimateTimeBounds(ipdId);
                var parsed = parseEstimateToDate(value);
                if (!parsed) {
                    return bounds.now;
                }
                var clamped = formatDateTimeLocal(parsed);
                if (clamped < bounds.min) {
                    return bounds.min;
                }
                if (clamped > bounds.max) {
                    return bounds.max;
                }
                return clamped;
            }

            /**
             * Validate typed estimate time without rewriting the field.
             * Returns { ok, local, error } — used only on Generate, not while typing.
             */
            function validateEstimateTimeValue(value, ipdId) {
                var raw = String(value || '').trim();
                if (!raw) {
                    return { ok: false, local: null, error: 'Enter an estimate time (DD-MM-YYYY HH:mm).' };
                }
                var parsed = parseEstimateToDate(raw);
                if (!parsed) {
                    return {
                        ok: false,
                        local: null,
                        error: 'Invalid date/time. Use DD-MM-YYYY HH:mm (example: 23-11-2026 15:52).'
                    };
                }
                var local = formatDateTimeLocal(parsed);
                var bounds = estimateTimeBounds(ipdId);
                if (local < bounds.min) {
                    return {
                        ok: false,
                        local: local,
                        error: 'Estimate time cannot be before admission time ('
                            + localValueToDisplay(bounds.min) + ').'
                    };
                }
                if (local > bounds.max) {
                    return {
                        ok: false,
                        local: local,
                        error: 'Estimate time cannot be after 11:59 PM of the current date ('
                            + localValueToDisplay(bounds.max) + ').'
                    };
                }
                return { ok: true, local: local, error: null };
            }

            function openEstimatePdf(ipdId, viewMode, tempAdmission) {
                var url = '{{ url("ipd/billing") }}/' + ipdId + '/export-estimate?view_mode=' + encodeURIComponent(viewMode);
                if (tempAdmission) {
                    url += '&temp_admission_at=' + encodeURIComponent(tempAdmission);
                }
                window.open(url, '_blank');
            }

            function escapeEstimateAttr(value) {
                return String(value)
                    .replace(/&/g, '&amp;')
                    .replace(/"/g, '&quot;')
                    .replace(/</g, '&lt;');
            }

            function promptTemporaryAdmission(ipdId, viewMode) {
                var bounds = estimateTimeBounds(ipdId);
                // Default to current time; max allows later today up to 23:59 for bed projection.
                var prefillLocal = bounds.now;
                var prefillDisplay = escapeEstimateAttr(localValueToDisplay(prefillLocal));
                var prefillPicker = escapeEstimateAttr(prefillLocal);
                Swal.fire({
                    icon: 'info',
                    title: 'Estimate time',
                    html: '<div style="text-align:left;width:100%;">'
                        + '<label for="temp_admission_at_text" style="font-size:12px;color:#555;display:block;margin-bottom:4px;">'
                        + 'Type date &amp; time (DD-MM-YYYY HH:mm) or use calendar'
                        + '</label>'
                        + '<div style="display:flex;gap:8px;align-items:center;width:100%;">'
                        + '<input id="temp_admission_at_text" type="text" inputmode="numeric" autocomplete="off" '
                        + 'class="swal2-input" style="width:100%;margin:0;flex:1;" '
                        + 'placeholder="DD-MM-YYYY HH:mm" value="' + prefillDisplay + '" '
                        + 'title="Type with keyboard, e.g. 23-11-2026 15:52. Range: admission → 11:59 PM today.">'
                        + '<input id="temp_admission_at_picker" type="datetime-local" step="60" '
                        + 'value="' + prefillPicker + '" '
                        + 'min="' + escapeEstimateAttr(bounds.min) + '" '
                        + 'max="' + escapeEstimateAttr(bounds.max) + '" '
                        + 'title="Open calendar / time picker" '
                        + 'style="width:42px;min-width:42px;max-width:42px;padding:0;margin:0;border:1px solid #d9d9d9;'
                        + 'border-radius:4px;height:42px;cursor:pointer;flex:0 0 42px;">'
                        + '</div>'
                        + '<div id="temp_admission_at_hint" style="font-size:11px;color:#777;margin-top:6px;">'
                        + 'Type freely — validation runs only when you click Generate. Allowed: admission → 11:59 PM today.'
                        + '</div>'
                        + '</div>',
                    showCancelButton: true,
                    confirmButtonText: 'Generate with this time',
                    cancelButtonText: 'Cancel',
                    confirmButtonColor: '#750096',
                    reverseButtons: true,
                    focusConfirm: false,
                    customClass: {
                        actions: 'estimate-time-swal-actions',
                        confirmButton: 'estimate-time-swal-confirm',
                        cancelButton: 'estimate-time-swal-cancel'
                    },
                    didOpen: function () {
                        var actions = document.querySelector('.estimate-time-swal-actions');
                        if (actions) {
                            actions.style.display = 'flex';
                            actions.style.flexDirection = 'row';
                            actions.style.flexWrap = 'nowrap';
                            actions.style.alignItems = 'center';
                            actions.style.justifyContent = 'center';
                            actions.style.gap = '0.5rem';
                            actions.style.width = '100%';
                        }
                        var textEl = document.getElementById('temp_admission_at_text');
                        var pickerEl = document.getElementById('temp_admission_at_picker');
                        var hintEl = document.getElementById('temp_admission_at_hint');
                        if (!textEl || !pickerEl) {
                            return;
                        }

                        var defaultHint = 'Type freely — validation runs only when you click Generate. Allowed: admission → 11:59 PM today.';

                        var setHint = function (message, isError) {
                            if (!hintEl) {
                                return;
                            }
                            hintEl.textContent = message || defaultHint;
                            hintEl.style.color = isError ? '#b42318' : '#777';
                        };

                        // Mouse/calendar only: write into text field. No silent rewrite while typing.
                        pickerEl.addEventListener('change', function () {
                            var nextBounds = estimateTimeBounds(ipdId);
                            pickerEl.min = nextBounds.min;
                            pickerEl.max = nextBounds.max;
                            var local = clampEstimateTimeValue(pickerEl.value, ipdId);
                            pickerEl.value = local;
                            textEl.value = localValueToDisplay(local);
                            setHint(defaultHint, false);
                            Swal.resetValidationMessage();
                        });

                        // While typing: never rewrite / clamp the field. Soft hint only if fully typed & out of range.
                        textEl.addEventListener('input', function () {
                            Swal.resetValidationMessage();
                            var raw = String(textEl.value || '').trim();
                            if (!raw) {
                                setHint(defaultHint, false);
                                return;
                            }
                            // Incomplete typing (e.g. "23-11-202") — do not interrupt.
                            if (!parseEstimateToDate(raw)) {
                                setHint('Keep typing… format DD-MM-YYYY HH:mm', false);
                                return;
                            }
                            var check = validateEstimateTimeValue(raw, ipdId);
                            if (!check.ok) {
                                setHint(check.error, true);
                                return;
                            }
                            // Valid complete value: refresh picker quietly, leave typed text as-is.
                            pickerEl.value = check.local;
                            setHint(defaultHint, false);
                        });

                        // Do not clamp/normalize on blur — that interrupts manual entry.
                        textEl.addEventListener('keydown', function (e) {
                            // Let Enter submit SweetAlert; validation happens in preConfirm only.
                            if (e.key === 'Enter') {
                                return;
                            }
                        });

                        pickerEl.addEventListener('click', function () {
                            try {
                                if (typeof pickerEl.showPicker === 'function') {
                                    pickerEl.showPicker();
                                }
                            } catch (err) {}
                        });

                        try {
                            textEl.focus();
                            textEl.select();
                        } catch (err) {}
                    },
                    preConfirm: function () {
                        var textEl = document.getElementById('temp_admission_at_text');
                        var pickerEl = document.getElementById('temp_admission_at_picker');
                        var raw = textEl ? String(textEl.value || '').trim() : '';
                        var check = validateEstimateTimeValue(raw, ipdId);
                        if (!check.ok) {
                            // Keep typed value — do not overwrite/clamp; user can fix it.
                            Swal.showValidationMessage(check.error);
                            return false;
                        }
                        if (pickerEl) {
                            pickerEl.value = check.local;
                        }
                        // Normalize display only after successful validation (on Generate).
                        if (textEl) {
                            textEl.value = localValueToDisplay(check.local);
                        }
                        return check.local;
                    }
                }).then(function (result) {
                    if (result.isConfirmed) {
                        openEstimatePdf(ipdId, viewMode, result.value);
                    }
                });
            }

            document.getElementById('exportApprovalPreviewBtn').addEventListener('click', function() {
                if (this.disabled) {
                    return;
                }
                var ipdId = document.getElementById('ipd_id').value;
                if (!ipdId) {
                    alert('Please select an IPD patient first');
                    return;
                }
                promptApprovalBillExport(ipdId, 'preview');
            });

            document.getElementById('exportApprovalBtn').addEventListener('click', function() {
                if (this.disabled) {
                    return;
                }
                var ipdId = document.getElementById('ipd_id').value;
                if (!ipdId) {
                    alert('Please select an IPD patient first');
                    return;
                }

                fetch('{{ url("ipd/billing") }}/' + ipdId + '/check-approval')
                    .then(response => response.json())
                    .then(data => {
                        if (data.can_export_approval) {
                            promptApprovalBillExport(ipdId, 'export');
                        } else {
                            Swal.fire({
                                icon: 'info',
                                title: 'Approval Bill',
                                html: '<div style="text-align:left;"><p style="margin-bottom:10px;">' +
                                    (data.message || 'Export Approval Bill is not available for this IPD right now.') +
                                    '</p></div>',
                                confirmButtonColor: '#750096',
                                confirmButtonText: 'OK',
                                width: '520px'
                            });
                        }
                    })
                    .catch(error => {
                        console.error('Error checking approval bill:', error);
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: 'Could not verify approval bill eligibility. Please try again.',
                            confirmButtonColor: '#750096'
                        });
                    });
            });

            function promptApprovalBillExport(ipdId, mode) {
                var path = mode === 'preview'
                    ? '/export-approval-preview'
                    : '/export-approval';
                Swal.fire({
                    icon: 'question',
                    title: 'Show Original Amount?',
                    text: 'Do you want to include the original package amount column on the approval bill?',
                    showCancelButton: true,
                    confirmButtonText: 'Yes',
                    cancelButtonText: 'No',
                    confirmButtonColor: '#750096',
                    cancelButtonColor: '#6c757d',
                    reverseButtons: true
                }).then((result) => {
                    if (result.isConfirmed) {
                        window.open('{{ url("ipd/billing") }}/' + ipdId + path + '?show_original_amount=1', '_blank');
                    } else if (result.dismiss === Swal.DismissReason.cancel) {
                        window.open('{{ url("ipd/billing") }}/' + ipdId + path, '_blank');
                    }
                });
            }

            document.getElementById('previewFinalBtn').addEventListener('click', function() {
                handleFinalBillAction('preview');
            });

            document.getElementById('generateFinalBtn').addEventListener('click', function() {
                handleFinalBillAction('generate');
            });

            const reopenDischargeBtn = document.getElementById('reopenDischargeBtn');
            if (reopenDischargeBtn) {
                reopenDischargeBtn.addEventListener('click', function() {
                    const ipdId = requireIpdId();
                    if (!ipdId) return;

                    Swal.fire({
                        title: 'Reopen Discharge',
                        html: '<p class="text-start mb-2">Admission and discharge date/time will stay locked. Charge dates must remain inside the stay window. Bed assignment times stay frozen (rate only).</p>',
                        input: 'textarea',
                        inputLabel: 'Reason (required)',
                        inputPlaceholder: 'Why are you reopening this discharge?',
                        inputAttributes: { 'aria-label': 'Reopen reason' },
                        showCancelButton: true,
                        confirmButtonText: 'Reopen',
                        confirmButtonColor: '#d39e00',
                        cancelButtonText: 'Cancel',
                        inputValidator: (value) => {
                            if (!value || value.trim().length < 5) {
                                return 'Please enter a reason (at least 5 characters).';
                            }
                        }
                    }).then((result) => {
                        if (!result.isConfirmed) return;
                        fetch('{{ url("ipd/billing") }}/' + ipdId + '/reopen-discharge', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrfToken()
                            },
                            body: JSON.stringify({ reason: result.value })
                        })
                        .then(r => r.json().then(data => ({ ok: r.ok, data })))
                        .then(({ ok, data }) => {
                            if (!ok || !data.success) {
                                Swal.fire({
                                    icon: 'error',
                                    title: 'Cannot reopen',
                                    text: data.message || 'Reopen failed',
                                    confirmButtonColor: '#750096'
                                });
                                return;
                            }
                            Swal.fire({
                                icon: 'success',
                                title: 'Reopened',
                                text: data.message || 'Discharge reopened.',
                                confirmButtonColor: '#750096'
                            }).then(() => {
                                refreshBillingActionButtons(ipdId);
                                if (typeof loadBreakup === 'function') {
                                    loadBreakup(ipdId);
                                } else {
                                    window.location.reload();
                                }
                            });
                        })
                        .catch(() => {
                            Swal.fire({
                                icon: 'error',
                                title: 'Error',
                                text: 'Unable to reopen discharge.',
                                confirmButtonColor: '#750096'
                            });
                        });
                    });
                });
            }

            function csrfToken() {
                const meta = document.querySelector('meta[name="csrf-token"]');
                return meta ? meta.getAttribute('content') : '';
            }

            function selectedIpdId() {
                return document.getElementById('ipd_id').value;
            }

            function requireIpdId() {
                const ipdId = selectedIpdId();
                if (ipdId) {
                    return ipdId;
                }
                Swal.fire({
                    icon: 'warning',
                    title: 'Selection Required',
                    text: 'Please select an IPD patient first',
                    confirmButtonColor: '#750096',
                    confirmButtonText: 'OK'
                });
                return null;
            }

            function openFinalPdf(ipdId, billStage) {
                var qs = billStage ? ('?bill_stage=' + encodeURIComponent(billStage)) : '';
                window.open('{{ url("ipd/billing") }}/' + ipdId + '/export-final' + qs, '_blank');
            }

            function setButtonEnabled(btn, enabled) {
                if (!btn) {
                    return;
                }
                btn.disabled = !enabled;
                if (enabled) {
                    btn.classList.remove('disabled');
                    btn.removeAttribute('aria-disabled');
                } else {
                    btn.classList.add('disabled');
                    btn.setAttribute('aria-disabled', 'true');
                }
            }

            function applyBillingActionButtons(status) {
                const estimateBtn = document.getElementById('exportEstimateBtn');
                const approvalPreviewBtn = document.getElementById('exportApprovalPreviewBtn');
                const approvalBtn = document.getElementById('exportApprovalBtn');
                const previewBtn = document.getElementById('previewFinalBtn');
                const generateBtn = document.getElementById('generateFinalBtn');
                const reopenBtn = document.getElementById('reopenDischargeBtn');
                const reopenBadge = document.getElementById('reopenBadge');

                const isInsurance = !!status.is_insurance;
                const discharged = !!status.discharged;
                const finalGenerated = !!status.final_bill_generated;
                const isReopened = !!status.is_reopened;
                const canReopen = !!status.can_reopen_discharge;
                const canPreviewApproval = !!status.can_preview_approval;
                const canExportApproval = !!status.can_export_approval;

                if (approvalPreviewBtn) {
                    approvalPreviewBtn.style.display = isInsurance ? 'inline-block' : 'none';
                }
                if (approvalBtn) {
                    approvalBtn.style.display = isInsurance ? 'inline-block' : 'none';
                }
                if (reopenBtn) {
                    reopenBtn.style.display = canReopen ? 'inline-block' : 'none';
                }
                if (reopenBadge) {
                    reopenBadge.style.display = isReopened ? 'inline-block' : 'none';
                }

                if (finalGenerated) {
                    setButtonEnabled(estimateBtn, false);
                    setButtonEnabled(approvalPreviewBtn, false);
                    setButtonEnabled(approvalBtn, false);
                    // Keep preview available after final bill (e.g. after money-receipt refunds)
                    // so Payment Details / Payment Summary still open like the report.
                    setButtonEnabled(previewBtn, true);
                    setButtonEnabled(generateBtn, true);
                    if (generateBtn) {
                        generateBtn.style.display = 'inline-block';
                        generateBtn.innerHTML = '<i class="fas fa-file-pdf me-1"></i> Generate Final Bill';
                    }
                    if (previewBtn) {
                        previewBtn.innerHTML = '<i class="fas fa-file-pdf me-1"></i> Preview Final Bill';
                    }
                    return;
                }

                setButtonEnabled(estimateBtn, true);
                setButtonEnabled(approvalPreviewBtn, canPreviewApproval);
                setButtonEnabled(approvalBtn, canExportApproval);
                setButtonEnabled(previewBtn, true);
                setButtonEnabled(generateBtn, true);
                if (generateBtn) {
                    generateBtn.style.display = 'inline-block';
                }
                if (previewBtn) {
                    previewBtn.innerHTML = '<i class="fas fa-file-pdf me-1"></i> Preview Final Bill';
                }
            }

            function refreshBillingActionButtons(ipdId) {
                return Promise.all([
                    fetch('{{ url("ipd/billing") }}/' + ipdId + '/check-discharged').then(r => r.json()).catch(() => ({})),
                    fetch('{{ url("ipd/billing") }}/' + ipdId + '/check-approval').then(r => r.json()).catch(() => ({}))
                ]).then(([dischargeStatus, approvalStatus]) => {
                    applyBillingActionButtons({
                        is_insurance: !!approvalStatus.is_insurance,
                        discharged: !!dischargeStatus.discharged,
                        final_bill_generated: !!dischargeStatus.final_bill_generated,
                        is_reopened: !!dischargeStatus.is_reopened,
                        can_reopen_discharge: !!dischargeStatus.can_reopen_discharge,
                        can_preview_approval: !!approvalStatus.can_preview_approval,
                        can_export_approval: !!approvalStatus.can_export_approval,
                    });
                    return dischargeStatus;
                });
            }

            function applyFinalBillButtonState(generated) {
                // Kept for compatibility; full state is applied via applyBillingActionButtons.
                const generateBtn = document.getElementById('generateFinalBtn');
                if (generateBtn) {
                    generateBtn.style.display = 'inline-block';
                }
            }

            function handleFinalBillAction(mode) {
                const ipdId = requireIpdId();
                if (!ipdId) {
                    return;
                }

                fetch('{{ url("ipd/billing") }}/' + ipdId + '/check-discharged')
                    .then(response => response.json())
                    .then(data => {
                        if (!data.discharged) {
                            Swal.fire({
                                icon: 'info',
                                title: 'Patient Not Discharged',
                                html: '<div style="text-align: left;"><p style="margin-bottom: 10px;">' +
                                      (data.message || 'Final bill can only be generated for discharged patients.') +
                                      '</p><p style="color: #666; font-size: 14px;">Please discharge the patient first before generating the final bill.</p></div>',
                                confirmButtonColor: '#750096',
                                confirmButtonText: 'OK',
                                width: '500px'
                            });
                            return;
                        }

                        refreshBillingActionButtons(ipdId);

                        if (mode === 'preview') {
                            // After final bill (including post-refund), still open the bill PDF
                            // so Payment Details / Payment Summary remain visible.
                            openFinalPdf(ipdId, data.final_bill_generated ? 'final_bill' : 'final_preview');
                            return;
                        }

                        if (data.final_bill_generated) {
                            openFinalPdf(ipdId, 'final_bill');
                            return;
                        }

                        const continueGenerate = function() {
                            runGenerateFinalBill(ipdId);
                        };

                        if (data.is_insurance && (!data.final_approval_amount || parseFloat(data.final_approval_amount) <= 0)) {
                            Swal.fire({
                                icon: 'warning',
                                title: 'Final Approval Amount not set',
                                html: '<p style="text-align:left;margin-bottom:10px;">For insurance patients, enter the <strong>Final Approval Amount</strong> from the insurer (and hospital discount if any), click <strong>Save billing amounts</strong>, then generate the final bill.</p>',
                                showCancelButton: true,
                                confirmButtonColor: '#750096',
                                confirmButtonText: 'Continue anyway',
                                cancelButtonText: 'Go back',
                            }).then(function(result) {
                                if (result.isConfirmed) {
                                    continueGenerate();
                                }
                            });
                        } else {
                            continueGenerate();
                        }
                    })
                    .catch(error => {
                        console.error('Error checking discharge status:', error);
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: 'Error checking discharge status. Please try again.',
                            confirmButtonColor: '#750096',
                            confirmButtonText: 'OK'
                        });
                    });
            }

            function runGenerateFinalBill(ipdId) {
                Swal.fire({
                    icon: 'question',
                    title: 'Generate Final Bill?',
                    html: '<p style="text-align:left;margin-bottom:0;">Generating the final bill will <strong>release the bed</strong>. Bed charges stop at discharge date and time. Continue?</p>',
                    showCancelButton: true,
                    confirmButtonColor: '#750096',
                    confirmButtonText: 'OK',
                    cancelButtonText: 'Cancel'
                }).then(function(result) {
                    if (!result.isConfirmed) {
                        return;
                    }

                    fetch('{{ url("ipd/billing") }}/' + ipdId + '/generate-final', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken()
                        },
                        body: JSON.stringify({})
                    })
                        .then(response => response.json().then(body => ({ ok: response.ok, body })))
                        .then(({ ok, body }) => {
                            if (!ok || !body.success) {
                                Swal.fire({
                                    icon: 'error',
                                    title: 'Generate failed',
                                    text: (body && body.message) ? body.message : 'Unable to generate the final bill.',
                                    confirmButtonColor: '#750096'
                                });
                                return;
                            }
                            refreshBillingActionButtons(ipdId);
                            const pdfUrl = body.pdf_url || ('{{ url("ipd/billing") }}/' + ipdId + '/export-final?bill_stage=final_bill');
                            window.open(pdfUrl, '_blank');
                        })
                        .catch(() => {
                            Swal.fire({
                                icon: 'error',
                                title: 'Error',
                                text: 'Unable to generate the final bill. Please try again.',
                                confirmButtonColor: '#750096'
                            });
                        });
                });
            }

            function loadBreakupBill(ipdId) {
                fetch('{{ url("ipd/billing") }}/' + ipdId + '/breakup')
                    .then(response => response.text())
                    .then(html => {
                        document.getElementById('breakupBillContent').innerHTML = html;
                        document.getElementById('breakupBillSection').style.display = 'block';
                        refreshBillingActionButtons(ipdId);
                        const inlineApprovalBtn = document.getElementById('exportApprovalBillBtn');
                        if (inlineApprovalBtn) {
                            inlineApprovalBtn.addEventListener('click', function() {
                                const targetIpdId = this.dataset.ipdId;
                                fetch('{{ url("ipd/billing") }}/' + targetIpdId + '/check-approval')
                                    .then(response => response.json())
                                    .then(data => {
                                        if (data.can_export_approval) {
                                            promptApprovalBillExport(targetIpdId, 'export');
                                        } else if (data.can_preview_approval) {
                                            promptApprovalBillExport(targetIpdId, 'preview');
                                        } else if (typeof Swal !== 'undefined') {
                                            Swal.fire({
                                                icon: 'info',
                                                title: 'Approval Bill',
                                                text: data.message || 'Approval bill is not available for this IPD right now.',
                                                confirmButtonColor: '#750096'
                                            });
                                        } else {
                                            alert(data.message || 'Approval bill is not available for this IPD right now.');
                                        }
                                    })
                                    .catch(() => {
                                        promptApprovalBillExport(targetIpdId, 'export');
                                    });
                            });
                        }
                        initDiscountForm();
                    })
                    .catch(error => {
                        console.error('Error loading bill breakup:', error);
                        document.getElementById('breakupBillContent').innerHTML = '<div class="alert alert-danger">Error loading bill breakup. Please try again.</div>';
                    });
            }

            function updateDiscountSummary() {
                const mouInput = document.getElementById('mou_discount');
                const specialInput = document.getElementById('special_discount');
                const duePartyInput = document.getElementById('due_patient_party_amount');
                const summaryCard = document.getElementById('paymentSummaryCard');
                const totalDiscountEl = document.getElementById('summaryTotalDiscount');
                const duePartyEl = document.getElementById('summaryDuePatientParty');
                const netBalanceEl = document.getElementById('summaryNetBalance');
                if (!summaryCard || !netBalanceEl) return;
                const outstanding = parseFloat(summaryCard.getAttribute('data-outstanding')) || 0;
                const mou = (mouInput ? parseFloat(mouInput.value) : 0) || 0;
                const special = (specialInput ? parseFloat(specialInput.value) : 0) || 0;
                const dueParty = (duePartyInput ? parseFloat(duePartyInput.value) : 0) || 0;
                const totalDiscount = mou + special;
                const netBalance = Math.max(0, outstanding - totalDiscount - dueParty);
                if (totalDiscountEl) totalDiscountEl.textContent = '₹ ' + totalDiscount.toFixed(2);
                if (duePartyEl) duePartyEl.textContent = '₹ ' + dueParty.toFixed(2);
                if (duePartyInput) duePartyInput.placeholder = '₹ ' + outstanding.toFixed(2);
                netBalanceEl.textContent = '₹ ' + netBalance.toFixed(2);
            }

            function initDiscountForm() {
                const form = document.getElementById('discountForm');
                const msgEl = document.getElementById('discountMessage');
                if (!form || !msgEl) return;
                const mouInput = document.getElementById('mou_discount');
                const specialInput = document.getElementById('special_discount');
                if (mouInput) {
                    mouInput.addEventListener('input', updateDiscountSummary);
                    mouInput.addEventListener('change', updateDiscountSummary);
                    mouInput.addEventListener('keyup', updateDiscountSummary);
                }
                if (specialInput) {
                    specialInput.addEventListener('input', updateDiscountSummary);
                    specialInput.addEventListener('change', updateDiscountSummary);
                    specialInput.addEventListener('keyup', updateDiscountSummary);
                }
                const duePartyInput = document.getElementById('due_patient_party_amount');
                if (duePartyInput) {
                    duePartyInput.addEventListener('input', updateDiscountSummary);
                    duePartyInput.addEventListener('change', updateDiscountSummary);
                    duePartyInput.addEventListener('keyup', updateDiscountSummary);
                }
                form.onsubmit = function(e) {
                    e.preventDefault();
                    const ipdId = form.querySelector('input[name="ipd_id"]').value;
                    const btn = document.getElementById('discountSaveBtn');
                    if (btn) btn.disabled = true;
                    msgEl.style.display = 'none';
                    const token = form.querySelector('input[name="_token"]').value;
                    const formData = new FormData(form);
                    formData.set('mou_discount', form.mou_discount.value ? parseFloat(form.mou_discount.value) : 0);
                    formData.set('special_discount', form.special_discount.value ? parseFloat(form.special_discount.value) : 0);
                    if (form.initial_approval_amount) {
                        formData.set('initial_approval_amount', form.initial_approval_amount.value ? parseFloat(form.initial_approval_amount.value) : 0);
                    }
                    if (form.final_approval_amount) {
                        formData.set('final_approval_amount', form.final_approval_amount.value ? parseFloat(form.final_approval_amount.value) : 0);
                    }
                    fetch('{{ url("ipd/billing") }}/' + ipdId + '/discount', {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': token,
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: formData
                    })
                    .then(r => r.json())
                    .then(data => {
                        if (data.success) {
                            msgEl.className = 'mt-2 small text-success';
                            msgEl.textContent = data.message + ' Total discount: ₹ ' + (data.total_discount || 0).toFixed(2);
                            msgEl.style.display = 'block';
                            // Update Payment Summary so outstanding / net balance reflect discount
                            const totalDiscountEl = document.getElementById('summaryTotalDiscount');
                            const netBalanceEl = document.getElementById('summaryNetBalance');
                            if (totalDiscountEl) totalDiscountEl.textContent = '₹ ' + (data.total_discount || 0).toFixed(2);
                            const duePartyEl = document.getElementById('summaryDuePatientParty');
                            if (duePartyEl && data.due_patient_party_amount != null) {
                                // After discount changes, suggest latest outstanding-after-discount as due amount
                                const suggestedDue = Math.max(0, parseFloat(data.outstanding_after_discount ?? (data.outstanding - (data.total_discount || 0))) || 0);
                                duePartyEl.textContent = '₹ ' + suggestedDue.toFixed(2);
                                if (duePartyInput) duePartyInput.value = suggestedDue.toFixed(2);
                            }
                            if (typeof data.outstanding !== 'undefined' && duePartyInput) {
                                const suggestedDue = Math.max(0, parseFloat(data.outstanding_after_discount ?? (data.outstanding - (data.total_discount || 0))) || 0);
                                duePartyInput.placeholder = '₹ ' + suggestedDue.toFixed(2);
                            }
                            if (netBalanceEl) netBalanceEl.textContent = '₹ ' + (data.net_balance != null ? data.net_balance.toFixed(2) : (data.outstanding - (data.total_discount || 0) - (data.due_patient_party_amount || 0)).toFixed(2));
                            const previewFinal = document.getElementById('previewFinalApproval');
                            const previewInitial = document.getElementById('previewInitialApproval');
                            const previewFurther = document.getElementById('previewRequestFurtherApproval');
                            const previewBal = document.getElementById('previewInsuranceBalance');
                            if (previewInitial && data.initial_approval_amount != null) {
                                previewInitial.textContent = '₹ ' + parseFloat(data.initial_approval_amount || 0).toFixed(2);
                            }
                            if (previewFurther && data.request_further_approval != null) {
                                previewFurther.textContent = '₹ ' + parseFloat(data.request_further_approval || 0).toFixed(2);
                            }
                            if (previewFinal && data.final_approval_amount != null) {
                                previewFinal.textContent = '₹ ' + parseFloat(data.final_approval_amount || 0).toFixed(2);
                            }
                            if (previewBal && data.balance_amount != null) {
                                previewBal.textContent = '₹ ' + parseFloat(data.balance_amount || 0).toFixed(2);
                            }
                            const previewHospital = document.getElementById('previewHospitalDiscount');
                            if (previewHospital && data.special_discount != null) {
                                previewHospital.textContent = '₹ ' + parseFloat(data.special_discount || 0).toFixed(2);
                            }
                        } else {
                            msgEl.className = 'mt-2 small text-danger';
                            msgEl.textContent = data.message || 'Failed to save discount.';
                            msgEl.style.display = 'block';
                        }
                    })
                    .catch(err => {
                        msgEl.className = 'mt-2 small text-danger';
                        msgEl.textContent = 'Error saving discount. Please try again.';
                        msgEl.style.display = 'block';
                    })
                    .finally(() => { if (btn) btn.disabled = false; });
                };

                const dueForm = document.getElementById('duePatientPartyForm');
                const dueMsgEl = document.getElementById('duePatientPartyMessage');
                if (dueForm && dueMsgEl) {
                    dueForm.onsubmit = function(e) {
                        e.preventDefault();
                        const ipdId = dueForm.querySelector('input[name="ipd_id"]').value;
                        const btn = document.getElementById('duePatientPartySaveBtn');
                        if (btn) btn.disabled = true;
                        dueMsgEl.style.display = 'none';
                        const token = dueForm.querySelector('input[name="_token"]').value;
                        const formData = new FormData(dueForm);
                        formData.set('due_patient_party_amount', dueForm.due_patient_party_amount.value ? parseFloat(dueForm.due_patient_party_amount.value) : 0);
                        fetch('{{ url("ipd/billing") }}/' + ipdId + '/due-patient-party', {
                            method: 'POST',
                            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
                            body: formData
                        })
                        .then(r => r.json())
                        .then(data => {
                            if (data.success) {
                                dueMsgEl.className = 'mt-2 small text-success';
                                dueMsgEl.textContent = data.message;
                                dueMsgEl.style.display = 'block';
                                const duePartyEl = document.getElementById('summaryDuePatientParty');
                                const netBalanceEl = document.getElementById('summaryNetBalance');
                                if (duePartyEl) duePartyEl.textContent = '₹ ' + (data.due_patient_party_amount || 0).toFixed(2);
                                if (netBalanceEl) netBalanceEl.textContent = '₹ ' + (data.net_balance != null ? data.net_balance.toFixed(2) : '0.00');
                                if (typeof data.outstanding !== 'undefined' && duePartyInput) {
                                    duePartyInput.placeholder = '₹ ' + parseFloat(data.outstanding).toFixed(2);
                                }
                            } else {
                                dueMsgEl.className = 'mt-2 small text-danger';
                                dueMsgEl.textContent = data.message || 'Failed to save.';
                                dueMsgEl.style.display = 'block';
                            }
                        })
                        .catch(() => {
                            dueMsgEl.className = 'mt-2 small text-danger';
                            dueMsgEl.textContent = 'Error saving. Please try again.';
                            dueMsgEl.style.display = 'block';
                        })
                        .finally(() => { if (btn) btn.disabled = false; });
                    };
                }
            }
        });
    </script>

@endsection