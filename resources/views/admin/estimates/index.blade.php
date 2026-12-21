@extends('layouts.adminLayout')

@section('content')
    <style>
        .estimate-search-results {
            max-height: 260px;
            overflow-y: auto;
            z-index: 20;
        }

        .estimate-test-list {
            max-height: 360px;
            overflow-y: auto;
        }

        .estimate-letterhead {
            width: 100%;
            margin-bottom: 16px;
            border-bottom: 2px solid #303030;
            padding-bottom: 10px;
        }

        .estimate-brand-table {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
        }

        .estimate-brand-table td {
            padding: 4px;
            vertical-align: middle;
        }

        .estimate-nabh-brand {
            width: 30%;
            text-align: center;
        }

        .estimate-nabh-brand img {
            display: block;
            max-width: 90px;
            max-height: 70px;
            margin: 0 auto 5px;
            object-fit: contain;
        }

        .estimate-nabh-code {
            display: block;
            font-size: 10px;
            white-space: nowrap;
        }

        .estimate-center-brand {
            width: 27%;
            text-align: center;
        }

        .estimate-center-brand img {
            display: inline-block;
            max-width: 165px;
            max-height: 70px;
            object-fit: contain;
        }

        .estimate-hospital-details {
            width: 43%;
            text-align: right;
            font-size: 11px;
            line-height: 1.35;
        }

        .estimate-hospital-details p {
            margin: 2px 0;
        }

        .estimate-hospital-name {
            font-size: 14px;
            font-weight: 700;
            text-transform: uppercase;
        }

        .estimate-document-title {
            margin: 10px 0 14px;
            padding-bottom: 8px;
            border-bottom: 2px solid #303030;
            text-align: center;
        }

        .estimate-document-title h3 {
            margin: 0;
            color: #ff3405;
            font-size: 17px;
            font-weight: 700;
            text-transform: uppercase;
        }

        .estimate-document-title p {
            margin: 3px 0 0;
            font-size: 11px;
        }

        .estimate-print-footer {
            width: 100%;
            margin-top: 24px;
            padding-top: 9px;
            border-top: 1px solid #303030;
            font-size: 10px;
        }

        .estimate-print-footer td:last-child {
            text-align: right;
        }

        @media print {
            @page {
                size: A4;
                margin: 12mm;
            }

            body * {
                visibility: hidden !important;
            }

            #estimate-print,
            #estimate-print * {
                visibility: visible !important;
            }

            #estimate-print {
                position: absolute;
                top: 0;
                left: 0;
                width: 100%;
                margin: 0;
                padding: 0 4mm;
                color: #000;
            }

            #estimate-print .estimate-nabh-brand img {
                max-width: 70px;
                max-height: 56px;
            }

            #estimate-print .estimate-center-brand img {
                max-width: 140px;
                max-height: 60px;
            }

            #estimate-print .estimate-nabh-code {
                font-size: 8px;
            }

            #estimate-print .estimate-hospital-details {
                font-size: 9px;
            }

            #estimate-print .estimate-hospital-name {
                font-size: 11px;
            }

            #estimate-print .estimate-document-title h3 {
                font-size: 15px;
            }

            #estimate-print table {
                width: 100%;
                border-collapse: collapse;
            }

            #estimate-print .table-bordered th,
            #estimate-print .table-bordered td {
                border: 1px solid #777;
                padding: 8px;
            }

            #estimate-print .estimate-brand-table td,
            #estimate-print .estimate-print-footer td {
                border: 0;
                padding: 4px;
            }

            #estimate-print .estimate-total {
                text-align: right;
            }
        }
    </style>

    <div class="content pb-0">
        <div class="row">
            <div class="col-12">
                <div class="card shadow-sm">
                    <div class="card-header d-flex align-items-center justify-content-between">
                        <div>
                            <h4 class="fw-bold mb-1">Patient Estimate</h4>
                            <p class="text-muted mb-0">Select a patient and tests to prepare a printable estimate.</p>
                        </div>
                        <button type="button" class="btn btn-primary no-print" id="print-estimate-button">
                            <i class="ti ti-printer me-1"></i>Print Estimate
                        </button>
                    </div>

                    <div class="card-body">
                        <div class="row gy-4 no-print">
                            <div class="col-12">
                                <h5 class="mb-3">Patient Details</h5>
                                <div class="row gy-3">
                                    <div class="col-md-3">
                                        <label for="patient-type" class="form-label">Patient Type</label>
                                        <select id="patient-type" class="form-select">
                                            <option value="">Select OPD or IPD</option>
                                            <option value="OPD">OPD</option>
                                            <option value="IPD">IPD</option>
                                        </select>
                                    </div>
                                    <div class="col-md-9 position-relative">
                                        <label for="patient-search" class="form-label">Find Existing Patient</label>
                                        <input type="search" id="patient-search" class="form-control"
                                            placeholder="Choose OPD/IPD first, then search by name or mobile"
                                            autocomplete="off" disabled>
                                        <div id="patient-search-results"
                                            class="list-group position-absolute w-100 estimate-search-results"></div>
                                    </div>
                                    <div class="col-md-3">
                                        <label for="patient-name" class="form-label">Patient Name</label>
                                        <input type="text" id="patient-name" class="form-control">
                                    </div>
                                    <div class="col-md-2">
                                        <label for="patient-age" class="form-label">Age</label>
                                        <input type="text" id="patient-age" class="form-control">
                                    </div>
                                    <div class="col-md-2">
                                        <label for="patient-gender" class="form-label">Gender</label>
                                        <select id="patient-gender" class="form-select">
                                            <option value="">Select</option>
                                            <option>Male</option>
                                            <option>Female</option>
                                            <option>Others</option>
                                        </select>
                                    </div>
                                    <div class="col-md-5">
                                        <label for="patient-mobile" class="form-label">Mobile</label>
                                        <input type="text" id="patient-mobile" class="form-control">
                                    </div>
                                    <div class="col-md-12">
                                        <label for="patient-address" class="form-label">Address</label>
                                        <input type="text" id="patient-address" class="form-control">
                                    </div>
                                </div>
                            </div>

                            <div class="col-12">
                                <hr>
                                <h5 class="mb-3">Select Investigation</h5>
                                <div class="row gy-3">
                                    <div class="col-md-4">
                                        <label for="investigation-type" class="form-label">Investigation Type</label>
                                        <select id="investigation-type" class="form-select">
                                            <option value="pathology">Pathology</option>
                                            <option value="radiology">Radiology</option>
                                        </select>
                                    </div>
                                    <div class="col-md-8">
                                        <label for="test-filter" class="form-label">Search Tests</label>
                                        <input type="search" id="test-filter" class="form-control"
                                            placeholder="Type a test name">
                                    </div>
                                    <div class="col-12">
                                        <div class="table-responsive estimate-test-list border rounded">
                                            <table class="table table-hover mb-0">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th style="width: 50px">Select</th>
                                                        <th>Test Name</th>
                                                        <th class="text-end">Rate</th>
                                                    </tr>
                                                </thead>
                                                <tbody id="available-tests">
                                                    <tr>
                                                        <td colspan="3" class="text-center text-muted py-3">
                                                            Select OPD or IPD to view applicable rates.
                                                        </td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div id="estimate-print" class="mt-4 border rounded p-4">
                            <header class="estimate-letterhead">
                                <table class="estimate-brand-table">
                                    <tr>
                                        <td class="estimate-nabh-brand">
                                            @if (file_exists(public_path('assets/images/nabh-logo.png')))
                                                <img src="{{ asset('assets/images/nabh-logo.png') }}" alt="NABH accreditation">
                                            @endif
                                            <span class="estimate-nabh-code">NABH/PESHCO-2018-3150/L-03</span>
                                        </td>
                                        <td class="estimate-center-brand">
                                            @if (file_exists(public_path('assets/images/logo.webp')))
                                                <img src="{{ asset('assets/images/logo.webp') }}" alt="Samaritan Hospital">
                                            @else
                                                <strong>{{ $hospital->name ?? config('app.name', 'Hospital') }}</strong>
                                            @endif
                                        </td>
                                        <td class="estimate-hospital-details">
                                            <p class="estimate-hospital-name">{{ $hospital->name ?? config('app.name', 'Hospital') }}</p>
                                            @if (!empty($hospital->address))
                                                <p>{{ $hospital->address }}</p>
                                            @endif
                                            @if (!empty($hospital->phone))
                                                <p><strong>Phone:</strong> {{ $hospital->phone }}</p>
                                            @endif
                                            @if (!empty($hospital->hospital_landline_1) || !empty($hospital->hospital_landline_2))
                                                <p><strong>Landline:</strong> {{ $hospital->hospital_landline_1 ?? '' }}{{ !empty($hospital->hospital_landline_1) && !empty($hospital->hospital_landline_2) ? ', ' : '' }}{{ $hospital->hospital_landline_2 ?? '' }}</p>
                                            @endif
                                            @if (!empty($hospital->email))
                                                <p><strong>E-mail:</strong> {{ $hospital->email }}</p>
                                            @endif
                                        </td>
                                    </tr>
                                </table>
                            </header>
                            <div class="estimate-document-title">
                                <h3>Pathology &amp; Radiology Estimate</h3>
                                <p>Estimate only — not a bill or payment receipt</p>
                            </div>
                            <div class="row gy-2 mb-4">
                                <div class="col-sm-6"><strong>Patient:</strong> <span id="print-patient-name">—</span></div>
                                <div class="col-sm-3"><strong>Type:</strong> <span id="print-patient-type">—</span></div>
                                <div class="col-sm-3"><strong>Date:</strong> <span id="print-date"></span></div>
                                <div class="col-sm-3"><strong>Age:</strong> <span id="print-patient-age">—</span></div>
                                <div class="col-sm-3"><strong>Gender:</strong> <span id="print-patient-gender">—</span></div>
                                <div class="col-sm-6"><strong>Mobile:</strong> <span id="print-patient-mobile">—</span></div>
                                <div class="col-12"><strong>Address:</strong> <span id="print-patient-address">—</span></div>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-bordered">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th>Investigation</th>
                                            <th>Test</th>
                                            <th class="text-end">Rate (₹)</th>
                                        </tr>
                                    </thead>
                                    <tbody id="selected-tests">
                                        <tr id="empty-estimate-row">
                                            <td colspan="4" class="text-center text-muted">No tests selected.</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <h5 class="estimate-total fw-bold">Total Estimate: ₹<span id="estimate-total">0.00</span></h5>
                            <table class="estimate-print-footer">
                                <tr>
                                    <td><strong>Print Date &amp; Time:</strong> <span id="print-generated-at"></span></td>
                                    <td><strong>Prepared By:</strong> {{ auth()->user()->username ?? auth()->user()->name ?? '—' }}</td>
                                </tr>
                            </table>
                        </div>
                        <p class="small text-muted mt-3 no-print">
                            This estimate is temporary and is not saved in the system. Use your browser's print dialog
                            to print it.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        (function () {
            const catalogs = {
                pathology: @json($pathologyTests),
                radiology: @json($radiologyTests)
            };
            const searchUrls = {
                OPD: @json(route('backend.searchOpdPatient')),
                IPD: @json(route('backend.searchIpdPatient'))
            };
            const selectedTests = new Map();
            const patientType = document.getElementById('patient-type');
            const patientSearch = document.getElementById('patient-search');
            const searchResults = document.getElementById('patient-search-results');
            const testType = document.getElementById('investigation-type');
            const testFilter = document.getElementById('test-filter');
            const availableTests = document.getElementById('available-tests');
            let searchTimer;

            function escapeText(value) {
                return value == null ? '' : String(value);
            }

            function currentRate(test) {
                if (!patientType.value) return 0;
                return Number(patientType.value === 'IPD' ? test.rate_ipd : test.rate_opd) || 0;
            }

            function updatePatientPreview() {
                const values = {
                    'print-patient-name': document.getElementById('patient-name').value.trim() || '—',
                    'print-patient-type': patientType.value || '—',
                    'print-patient-age': document.getElementById('patient-age').value.trim() || '—',
                    'print-patient-gender': document.getElementById('patient-gender').value || '—',
                    'print-patient-mobile': document.getElementById('patient-mobile').value.trim() || '—',
                    'print-patient-address': document.getElementById('patient-address').value.trim() || '—'
                };

                Object.keys(values).forEach(function (id) {
                    document.getElementById(id).textContent = values[id];
                });
            }

            function renderEstimate() {
                const body = document.getElementById('selected-tests');
                body.replaceChildren();
                let total = 0;
                let index = 0;

                selectedTests.forEach(function (test) {
                    const rate = currentRate(test);
                    total += rate;
                    index += 1;
                    const row = document.createElement('tr');
                    [String(index), test.type, test.name, rate.toFixed(2)].forEach(function (value, cellIndex) {
                        const cell = document.createElement('td');
                        cell.textContent = value;
                        if (cellIndex === 3) cell.className = 'text-end';
                        row.appendChild(cell);
                    });
                    body.appendChild(row);
                });

                if (!index) {
                    const row = document.createElement('tr');
                    const cell = document.createElement('td');
                    cell.colSpan = 4;
                    cell.className = 'text-center text-muted';
                    cell.textContent = 'No tests selected.';
                    row.appendChild(cell);
                    body.appendChild(row);
                }

                document.getElementById('estimate-total').textContent = total.toFixed(2);
                updatePatientPreview();
            }

            function renderAvailableTests() {
                availableTests.replaceChildren();
                const type = testType.value;
                const query = testFilter.value.trim().toLowerCase();

                if (!patientType.value) {
                    const row = availableTests.insertRow();
                    const cell = row.insertCell();
                    cell.colSpan = 3;
                    cell.className = 'text-center text-muted py-3';
                    cell.textContent = 'Select OPD or IPD to view applicable rates.';
                    return;
                }

                const filteredTests = catalogs[type].filter(function (test) {
                    return escapeText(test.name).toLowerCase().includes(query);
                });

                if (!filteredTests.length) {
                    const row = availableTests.insertRow();
                    const cell = row.insertCell();
                    cell.colSpan = 3;
                    cell.className = 'text-center text-muted py-3';
                    cell.textContent = 'No tests found.';
                    return;
                }

                filteredTests.forEach(function (test) {
                    const key = type + ':' + test.id;
                    const row = availableTests.insertRow();
                    const checkboxCell = row.insertCell();
                    const checkbox = document.createElement('input');
                    checkbox.type = 'checkbox';
                    checkbox.className = 'form-check-input estimate-test-checkbox';
                    checkbox.checked = selectedTests.has(key);
                    checkbox.dataset.key = key;
                    checkboxCell.appendChild(checkbox);

                    row.insertCell().textContent = escapeText(test.name);
                    const rateCell = row.insertCell();
                    rateCell.className = 'text-end';
                    rateCell.textContent = currentRate(test).toFixed(2);
                });
            }

            patientType.addEventListener('change', function () {
                patientSearch.disabled = !patientType.value;
                patientSearch.value = '';
                searchResults.replaceChildren();
                renderAvailableTests();
                renderEstimate();
            });

            document.querySelectorAll('#patient-name, #patient-age, #patient-gender, #patient-mobile, #patient-address')
                .forEach(function (input) {
                    input.addEventListener('input', updatePatientPreview);
                    input.addEventListener('change', updatePatientPreview);
                });

            testType.addEventListener('change', renderAvailableTests);
            testFilter.addEventListener('input', renderAvailableTests);

            availableTests.addEventListener('change', function (event) {
                const checkbox = event.target.closest('.estimate-test-checkbox');
                if (!checkbox) return;

                const parts = checkbox.dataset.key.split(':');
                const category = parts[0];
                const testId = parts[1];
                const test = catalogs[category].find(function (item) {
                    return String(item.id) === testId;
                });

                if (!test) return;
                if (checkbox.checked) {
                    selectedTests.set(checkbox.dataset.key, {
                        id: test.id,
                        name: test.name,
                        type: category === 'pathology' ? 'Pathology' : 'Radiology',
                        rate_opd: test.rate_opd,
                        rate_ipd: test.rate_ipd
                    });
                } else {
                    selectedTests.delete(checkbox.dataset.key);
                }
                renderEstimate();
            });

            patientSearch.addEventListener('input', function () {
                window.clearTimeout(searchTimer);
                const search = patientSearch.value.trim();
                searchResults.replaceChildren();

                if (search.length < 3 || !patientType.value) return;

                searchTimer = window.setTimeout(function () {
                    const url = new URL(searchUrls[patientType.value], window.location.origin);
                    url.searchParams.set('search', search);

                    fetch(url.toString(), { headers: { 'Accept': 'application/json' } })
                        .then(function (response) {
                            if (!response.ok) throw new Error('Patient search failed.');
                            return response.json();
                        })
                        .then(function (patients) {
                            searchResults.replaceChildren();
                            if (!patients.length) {
                                const empty = document.createElement('div');
                                empty.className = 'list-group-item text-muted';
                                empty.textContent = 'No matching patients. You can enter patient details manually.';
                                searchResults.appendChild(empty);
                                return;
                            }
                            patients.forEach(function (patient) {
                                const result = document.createElement('button');
                                result.type = 'button';
                                result.className = 'list-group-item list-group-item-action';
                                result.textContent = [patient.patient_name, patient.mobile].filter(Boolean).join(' — ');
                                result.addEventListener('click', function () {
                                    document.getElementById('patient-name').value = patient.patient_name || '';
                                    document.getElementById('patient-age').value = patient.age || '';
                                    document.getElementById('patient-gender').value = patient.gender || '';
                                    document.getElementById('patient-mobile').value = patient.mobile || '';
                                    document.getElementById('patient-address').value = patient.address || '';
                                    patientSearch.value = result.textContent;
                                    searchResults.replaceChildren();
                                    updatePatientPreview();
                                });
                                searchResults.appendChild(result);
                            });
                        })
                        .catch(function (error) {
                            searchResults.replaceChildren();
                            const message = document.createElement('div');
                            message.className = 'list-group-item text-danger';
                            message.textContent = error.message;
                            searchResults.appendChild(message);
                        });
                }, 250);
            });

            document.getElementById('print-estimate-button').addEventListener('click', function () {
                if (!patientType.value) {
                    window.alert('Select OPD or IPD before printing.');
                    return;
                }
                if (!document.getElementById('patient-name').value.trim()) {
                    window.alert('Enter or select a patient name before printing.');
                    return;
                }
                if (!selectedTests.size) {
                    window.alert('Select at least one pathology or radiology test before printing.');
                    return;
                }
                document.getElementById('print-generated-at').textContent = new Date().toLocaleString();
                window.print();
            });

            document.getElementById('print-date').textContent = new Date().toLocaleDateString();
            document.getElementById('print-generated-at').textContent = new Date().toLocaleString();
            renderAvailableTests();
            renderEstimate();
        })();
    </script>
@endsection
