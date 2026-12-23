@extends('layouts.adminLayout')
@section('content')

<div class="row px-5 py-4">
    <div class="col-12">
        <div class="card shadow-sm">
            <div class="card-header" style="background: linear-gradient(-90deg, #75009673 0%, #CB6CE673 100%)">
                <h5 class="mb-0" style="color: #750096">
                    <i class="fas fa-receipt me-2"></i>Money/Refund Receipt - New
                </h5>
            </div>
            <div class="card-body">
                @if ($errors->any())
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('money-receipt.store') }}" id="moneyReceiptForm">
                    @csrf

                    <!-- Receipt Detail Section -->
                    <div class="card mb-3">
                        <div class="card-header bg-light">
                            <h6 class="mb-0"><i class="fas fa-file-invoice me-2"></i>Receipt Detail</h6>
                        </div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-md-3">
                                    <label class="form-label">Receipt No.</label>
                                    <input type="text" id="receipt_no_display" class="form-control" value="{{ $nextReceiptNo ?? 'Auto-generated' }}" readonly>
                                    <small class="text-muted">Latest receipt number</small>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Date <span class="text-danger">*</span></label>
                                    <input type="date" name="payment_date" id="payment_date" class="form-control" 
                                        value="{{ old('payment_date', date('Y-m-d')) }}" required>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Time</label>
                                    <input type="time" class="form-control" 
                                        value="{{ date('H:i:s') }}" readonly>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Receipt Type <span class="text-danger">*</span></label>
                                    <select name="receipt_type" class="form-select" required>
                                        <option value="">-- Select --</option>
                                        @foreach($receiptTypes as $type)
                                            <option value="{{ $type }}" {{ old('receipt_type', request('receipt_type', 'Current')) == $type ? 'selected' : '' }}>
                                                {{ $type }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Slip No.</label>
                                    <input type="text" name="slip_no" class="form-control" 
                                        value="{{ old('slip_no') }}" placeholder="Slip Number">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Booking No.</label>
                                    <input type="text" name="booking_no" class="form-control" 
                                        value="{{ old('booking_no') }}" placeholder="Booking Number">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Patient Detail Section -->
                    <div class="card mb-3">
                        <div class="card-header bg-light">
                            <h6 class="mb-0"><i class="fas fa-user me-2"></i>Patient Detail</h6>
                        </div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">Patient Name <span class="text-danger">*</span></label>
                                    <div class="autocomplete-container">
                                        <input type="text" id="patient_search" class="form-control" 
                                            placeholder="Search by IPD/OPD No, Patient Name, or Phone" autocomplete="off"
                                            value="{{ old('patient_name', $selectedPatient->patient_name ?? '') }}" required>
                                        <input type="hidden" name="patient_id" id="patient_id" value="{{ old('patient_id', $selectedPatient->id ?? '') }}">
                                        <input type="hidden" name="ipd_id" id="ipd_id" value="{{ old('ipd_id') }}">
                                        <input type="hidden" name="opd_id" id="opd_id" value="{{ old('opd_id', $selectedOpd->id ?? '') }}">
                                        <div id="patient_suggestions" class="autocomplete-suggestions"></div>
                                    </div>
                                    <small class="text-muted">Start typing to search (IPD/OPD No, Patient Name, Phone)</small>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Phone</label>
                                    <input type="text" id="patient_phone" class="form-control" readonly value="{{ $selectedPatient->mobileno ?? '' }}">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Address</label>
                                    <input type="text" id="patient_address" class="form-control" readonly value="{{ $selectedPatient->address ?? '' }}">
                                </div>
                                <div class="col-md-12">
                                    <label class="form-label">Final Bill No.</label>
                                    <input type="text" name="final_bill_no" id="final_bill_no" class="form-control" 
                                        value="{{ old('final_bill_no') }}" readonly placeholder="Will auto-populate if final bill exists">
                                    <small class="text-muted">Auto-populated from patient's IPD/OPD records</small>
                                </div>
                                <div class="col-md-6" id="casePrescriptionField" style="display: none;">
                                    <label class="form-label">Case/Prescription No.</label>
                                    <input type="text" name="case_prescription_no" id="case_prescription_no" class="form-control" 
                                        readonly placeholder="Will auto-populate based on receipt type">
                                    <small class="text-muted">Auto-populated for OPD/IPD Doctor Consultation, Pathology, and Radiology</small>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label">Age</label>
                                    <input type="text" id="patient_age" class="form-control" readonly>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label">Sex</label>
                                    <input type="text" id="patient_sex" class="form-control" readonly>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label">Marital Status</label>
                                    <input type="text" id="patient_marital" class="form-control" readonly>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Guardian</label>
                                    <input type="text" id="patient_guardian" class="form-control" readonly>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Area/P.S.</label>
                                    <input type="text" id="patient_area" class="form-control" readonly>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Doctor Charges (when IPD linked) -->
                    <div class="card mb-3" id="doctorChargesCard" style="display: none;">
                        <div class="card-header bg-light">
                            <h6 class="mb-0"><i class="fas fa-user-doctor me-2"></i>Doctor Charges</h6>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6">
                                    <label class="form-label">Doctor</label>
                                    <input type="text" id="doctor_name" class="form-control" readonly>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Amount</label>
                                    <input type="text" id="doctor_charges" class="form-control" readonly>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Selectable Pathology / Radiology / IPD bills -->
                    <div class="card mb-3" id="selectableBillsCard" style="display: none;">
                        <div class="card-header bg-light d-flex justify-content-between align-items-center">
                            <h6 class="mb-0"><i class="fas fa-list-check me-2"></i>Select Bills (Pathology / Radiology / IPD)</h6>
                            <div class="d-flex flex-wrap gap-3 align-items-center">
                                <div class="form-check mb-0" id="collectFullAmountWrap">
                                    <input class="form-check-input" type="checkbox" id="collect_full_amount">
                                    <label class="form-check-label" for="collect_full_amount">Collect full amount</label>
                                </div>
                                <div class="form-check mb-0">
                                    <input class="form-check-input" type="checkbox" id="select_all_bills">
                                    <label class="form-check-label" for="select_all_bills">Select all with balance</label>
                                </div>
                            </div>
                        </div>
                        <div class="card-body p-0">
                            <div id="selectableBillsEmpty" class="p-3 text-muted small">Select an IPD/OPD patient to load bills.</div>
                            <div class="table-responsive" id="selectableBillsTableWrap" style="display: none; max-height: 320px; overflow-y: auto;">
                                <table class="table table-sm table-hover mb-0 align-middle">
                                    <thead class="table-light sticky-top">
                                        <tr>
                                            <th style="width: 40px;"></th>
                                            <th>Type</th>
                                            <th>Bill No.</th>
                                            <th>Date</th>
                                            <th>Prescription / Visit</th>
                                            <th>Description</th>
                                            <th class="text-end">Net</th>
                                            <th class="text-end">Paid</th>
                                            <th class="text-end">Balance</th>
                                            <th class="text-end" style="width: 130px;">Pay Amount</th>
                                        </tr>
                                    </thead>
                                    <tbody id="selectableBillsBody"></tbody>
                                </table>
                            </div>
                            <div id="billTestsPanel" class="p-3 border-top" style="display:none;"></div>
                            <div class="px-3 py-2 border-top small text-muted d-flex justify-content-between align-items-center gap-2 flex-wrap">
                                <div>
                                    <div id="selectableBillsSummary">No bills selected</div>
                                    <div id="allocationStatus" class="mt-1">One bill: enter a part amount on Amount or Pay Amount. Two or more bills: allocate each bill in the popup, or tick Collect full amount to take every selected balance.</div>
                                </div>
                                <button type="button" class="btn btn-sm btn-outline-primary" id="adjustBillAmountsBtn" style="display:none;">Adjust amounts</button>
                            </div>
                        </div>
                    </div>

                    <!-- Payment Detail Section -->
                    <div class="card mb-3">
                        <div class="card-header bg-light">
                            <h6 class="mb-0"><i class="fas fa-money-bill-wave me-2"></i>Payment Detail</h6>
                        </div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-md-3">
                                    <label class="form-label">Amount (₹) <span class="text-danger">*</span></label>
                                    <input type="number" step="0.01" min="0.01" name="amount" id="receipt_amount" class="form-control" 
                                        value="{{ old('amount') }}" placeholder="0.00" required>
                                    <small id="amountHelp" class="text-muted">For one pathology or radiology bill, enter the part-payment amount here.</small>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Discount (₹)</label>
                                    <input type="number" step="0.01" min="0" name="discount" class="form-control"
                                        value="{{ old('discount', 0) }}" placeholder="0.00">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">TDS (₹)</label>
                                    <input type="number" step="0.01" min="0" name="tds" class="form-control" 
                                        value="{{ old('tds', 0) }}" placeholder="0.00">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Final Amount (₹)</label>
                                    <input type="text" id="final_amount_display" class="form-control"
                                        value="0.00" readonly>
                                    <small class="text-muted">Amount - Discount - TDS</small>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Remarks</label>
                                    <select name="remarks" id="receipt_remarks" class="form-select">
                                        <option value="">-- Select --</option>
                                        <option value="Advance Payment">Advance Payment</option>
                                        <option value="Partial Payment">Partial Payment</option>
                                        <option value="Full Payment">Full Payment</option>
                                        <option value="Due Payment">Due Payment</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Payment Type <span class="text-danger">*</span></label>
                                    <select name="payment_mode" class="form-select" required>
                                        <option value="">-- Select --</option>
                                        @foreach($paymentModes as $mode)
                                            <option value="{{ $mode }}" {{ old('payment_mode') == $mode ? 'selected' : '' }}>
                                                {{ $mode }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Paid By</label>
                                    <input type="text" name="paid_by" class="form-control" 
                                        value="{{ old('paid_by') }}" placeholder="Name of payer">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Narration</label>
                                    <input type="text" name="narration" class="form-control" 
                                        value="{{ old('narration') }}" placeholder="Narration">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Note</label>
                                    <input type="text" name="note" class="form-control" 
                                        value="{{ old('note') }}" placeholder="Additional notes">
                                </div>
                            </div>

                            <!-- Cheque Detail (shown when Payment Type is Cheque or Card) -->
                            <div class="row g-3 mt-2" id="chequeFields" style="display: none;">
                                <div class="col-md-4">
                                    <label class="form-label">Bank Name</label>
                                    <input type="text" name="bank_name" id="cheque_bank_name" class="form-control" 
                                        value="{{ old('bank_name') }}" placeholder="Bank Name">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Cheque Receipt Date</label>
                                    <input type="date" name="cheque_date" class="form-control" 
                                        value="{{ old('cheque_date', date('Y-m-d')) }}">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Cheque / CARD No.</label>
                                    <input type="text" name="cheque_no" class="form-control" 
                                        value="{{ old('cheque_no') }}" placeholder="Cheque or Card Number">
                                </div>
                            </div>

                            <!-- UPI / Online / Transfer to Bank (Transaction or Reference No.; Bank Name only for Transfer) -->
                            <div class="row g-3 mt-2" id="upiTransferFields" style="display: none;">
                                <div class="col-md-4" id="transferBankNameCol" style="display: none;">
                                    <label class="form-label">Bank Name</label>
                                    <input type="text" name="bank_name" id="transfer_bank_name" class="form-control" 
                                        value="{{ old('bank_name') }}" placeholder="Bank Name">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Transaction / Reference No.</label>
                                    <input type="text" name="payment_reference" class="form-control" 
                                        value="{{ old('payment_reference') }}" placeholder="UPI ref, transaction ID, or transfer reference">
                                </div>
                            </div>

                            <div class="row g-3 mt-2">
                                <div class="col-md-6">
                                    <label class="form-label">Received By</label>
                                    <input type="text" class="form-control" 
                                        value="{{ Auth::user()->name ?? 'Current User' }}" readonly>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Current User</label>
                                    <input type="text" class="form-control" 
                                        value="{{ Auth::user()->name ?? 'Current User' }}" readonly>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Action Buttons -->
                    <div class="d-flex justify-content-between">
                        <a href="{{ route('money-receipt.index') }}" class="btn btn-secondary">
                            <i class="ti ti-arrow-left me-1"></i>Back to List
                        </a>
                        <div>
                            <button type="button" class="btn btn-warning" id="moneyReceiptResetBtn">
                                <i class="ti ti-refresh me-1"></i>Reset
                            </button>
                            <button type="submit" class="btn btn-primary">
                                <i class="ti ti-device-floppy me-1"></i>Save Receipt
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="billAllocationModal" tabindex="-1" aria-labelledby="billAllocationModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="billAllocationModalLabel">Allocate payment across selected bills</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-3">Enter the amount to collect on each selected bill. The receipt total is the sum of these amounts. Each amount must be greater than zero and cannot exceed that bill’s balance. IPD charge bills are collected in full.</p>
                <div id="billAllocationError" class="alert alert-danger py-2" style="display:none;"></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Type</th>
                                <th>Bill No.</th>
                                <th>Description</th>
                                <th class="text-end">Paid</th>
                                <th class="text-end">Balance</th>
                                <th class="text-end" style="width:150px;">Collect now</th>
                                <th class="text-end">Balance after</th>
                                <th style="width:70px;"></th>
                            </tr>
                        </thead>
                        <tbody id="billAllocationBody"></tbody>
                    </table>
                </div>
                <div class="row g-2 mt-3 small">
                    <div class="col-md-4 d-flex justify-content-between"><span>Selected balance</span><strong id="billAllocationBalanceTotal">₹ 0.00</strong></div>
                    <div class="col-md-4 d-flex justify-content-between"><span>Collect now</span><strong id="billAllocationTotal">₹ 0.00</strong></div>
                    <div class="col-md-4 d-flex justify-content-between"><span>Balance after this receipt</span><strong id="billAllocationRemainTotal">₹ 0.00</strong></div>
                </div>
            </div>
            <div class="modal-footer justify-content-between">
                <button type="button" class="btn btn-outline-secondary" id="billAllocationFullBtn">Collect full amount</button>
                <div>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="billAllocationApplyBtn">Apply amounts</button>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.autocomplete-container {
    position: relative !important;
    z-index: 1;
}
.autocomplete-suggestions {
    position: absolute !important;
    top: 100% !important;
    left: 0 !important;
    right: 0 !important;
    background: white !important;
    border: 1px solid #ddd !important;
    border-top: none !important;
    max-height: 200px !important;
    overflow-y: auto !important;
    z-index: 99999 !important;
    display: none !important;
    visibility: visible !important;
    opacity: 1 !important;
    box-shadow: 0 4px 6px rgba(0,0,0,0.1) !important;
    width: 100% !important;
    margin-top: 0 !important;
}
.autocomplete-suggestions[style*="display: block"] {
    display: block !important;
    visibility: visible !important;
    opacity: 1 !important;
}
.autocomplete-suggestion {
    padding: 10px;
    cursor: pointer;
    border-bottom: 1px solid #f0f0f0;
}
.autocomplete-suggestion:hover {
    background-color: #f8f9fa;
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    console.log('Money Receipt form loaded'); // Debug
    // Update receipt number when payment date changes
    const paymentDateInput = document.getElementById('payment_date');
    const receiptNoDisplay = document.getElementById('receipt_no_display');
    
    if (paymentDateInput && receiptNoDisplay) {
        function updateReceiptNo() {
            const paymentDate = paymentDateInput.value;
            if (paymentDate) {
                fetch('{{ route("money-receipt.api.next-receipt-no") }}?payment_date=' + paymentDate)
                    .then(r => r.json())
                    .then(data => {
                        if (data.receipt_no) {
                            receiptNoDisplay.value = data.receipt_no;
                        }
                    })
                    .catch(err => {
                        console.error('Error fetching receipt number:', err);
                    });
            }
        }
        
        // Update on date change
        paymentDateInput.addEventListener('change', updateReceiptNo);
        
        // Initial update
        updateReceiptNo();
    }

    // Payment Mode change - show/hide cheque, UPI/Online/Transfer fields
    const paymentModeSelect = document.querySelector('select[name="payment_mode"]');
    const amountInput = document.querySelector('input[name="amount"]');
    const amountHelp = document.getElementById('amountHelp');
    const discountInput = document.querySelector('input[name="discount"]');
    const tdsInput = document.querySelector('input[name="tds"]');
    const finalAmountDisplay = document.getElementById('final_amount_display');
    const chequeFields = document.getElementById('chequeFields');
    const upiTransferFields = document.getElementById('upiTransferFields');
    const transferBankNameCol = document.getElementById('transferBankNameCol');
    const chequeBankName = document.getElementById('cheque_bank_name');
    const transferBankName = document.getElementById('transfer_bank_name');

    function togglePaymentExtraFields() {
        const mode = paymentModeSelect ? paymentModeSelect.value : '';
        const isChequeCard = (mode === 'Cheque' || mode === 'Card');
        const isUpiOnline = (mode === 'UPI' || mode === 'Online');
        const isTransfer = (mode === 'Transfer to Bank Account');

        if (chequeFields) {
            chequeFields.style.display = isChequeCard ? 'block' : 'none';
        }
        if (upiTransferFields) {
            upiTransferFields.style.display = (isUpiOnline || isTransfer) ? 'block' : 'none';
        }
        if (transferBankNameCol) {
            transferBankNameCol.style.display = isTransfer ? 'block' : 'none';
        }
        // Only one bank_name should be submitted: Cheque/Card use cheque field, Transfer uses transfer field
        if (chequeBankName) chequeBankName.name = isChequeCard ? 'bank_name' : 'bank_name_skip';
        if (transferBankName) transferBankName.name = isTransfer ? 'bank_name' : 'bank_name_skip';
    }

    if (paymentModeSelect) {
        paymentModeSelect.addEventListener('change', togglePaymentExtraFields);
        togglePaymentExtraFields();
    }

    function updateFinalAmountDisplay() {
        if (!finalAmountDisplay) return;
        const amount = parseFloat(amountInput?.value || 0) || 0;
        const discount = parseFloat(discountInput?.value || 0) || 0;
        const tds = parseFloat(tdsInput?.value || 0) || 0;
        const finalAmount = Math.max(0, amount - discount - tds);
        finalAmountDisplay.value = finalAmount.toFixed(2);
    }

    [amountInput, discountInput, tdsInput].forEach((el) => {
        if (el) {
            el.addEventListener('input', updateFinalAmountDisplay);
            el.addEventListener('change', updateFinalAmountDisplay);
        }
    });
    if (amountInput) {
        amountInput.addEventListener('input', function() {
            const payInput = selectedPartialPayInput();
            if (!payInput || amountInput.readOnly) return;
            payInput.value = amountInput.value;
            updateSelectedBillsAmount(true);
        });
        amountInput.addEventListener('change', syncSingleBillPayAmountFromHeader);
    }
    updateFinalAmountDisplay();

    // Receipt Type change - show/hide case/prescription number field
    const receiptTypeSelect = document.querySelector('select[name="receipt_type"]');
    const moneyReceiptForm = document.getElementById('moneyReceiptForm');
    const casePrescriptionField = document.getElementById('casePrescriptionField');
    const casePrescriptionInput = document.getElementById('case_prescription_no');
    const ipdIdInput = document.getElementById('ipd_id');
    const opdIdInput = document.getElementById('opd_id');

    if (moneyReceiptForm && receiptTypeSelect) {
        moneyReceiptForm.addEventListener('submit', function(e) {
            if (typeof syncSingleBillPayAmountFromHeader === 'function') {
                syncSingleBillPayAmountFromHeader();
            }
            if (typeof allocationRequiredBeforeSave === 'function' && allocationRequiredBeforeSave()) {
                e.preventDefault();
                openBillAllocationModal(false);
                return;
            }
            if (typeof selectedBillAmountsAreValid === 'function' && !selectedBillAmountsAreValid()) {
                e.preventDefault();
                return;
            }
            const registrationReceiptTypes = ['REG.FEES', 'REG.FEES+OPD Doctor Consultation'];
            if (registrationReceiptTypes.includes(receiptTypeSelect.value)) {
                moneyReceiptForm.target = '_blank';
            } else {
                moneyReceiptForm.removeAttribute('target');
            }
        });
    }
    
    function updateCasePrescriptionNo() {
        const receiptType = receiptTypeSelect ? receiptTypeSelect.value : '';
        const opdId = opdIdInput ? opdIdInput.value : '';
        const ipdId = ipdIdInput ? ipdIdInput.value : '';
        
        // Receipt types that need case/prescription number
        const showFieldTypes = [
            'OPD Doctor Consultation', 
            'OPD Pathology', 
            'OPD Radiology', 
            'IPD Pathology', 
            'IPD Radiology',
            'IPD Pharmacy'
        ];
        
        if (showFieldTypes.includes(receiptType) && (opdId || ipdId)) {
            casePrescriptionField.style.display = 'block';
            
            // Fetch case/prescription number
            const params = new URLSearchParams({
                receipt_type: receiptType,
                opd_id: opdId || '',
                ipd_id: ipdId || ''
            });
            
            fetch('{{ route("money-receipt.api.case-prescription-no") }}?' + params)
                .then(r => r.json())
                .then(data => {
                    if (data.case_prescription_no) {
                        casePrescriptionInput.value = data.case_prescription_no;
                    } else {
                        casePrescriptionInput.value = '';
                    }
                })
                .catch(err => {
                    console.error('Error fetching case/prescription number:', err);
                    casePrescriptionInput.value = '';
                });
        } else {
            casePrescriptionField.style.display = 'none';
            casePrescriptionInput.value = '';
        }
    }
    
    if (receiptTypeSelect) {
        receiptTypeSelect.addEventListener('change', updateCasePrescriptionNo);
    }

    // Patient autocomplete (searches IPD numbers, patient name, phone)
    const patientInput = document.getElementById('patient_search');
    const patientSuggestions = document.getElementById('patient_suggestions');
    const patientIdInput = document.getElementById('patient_id');
    // ipdIdInput and opdIdInput already declared above for case/prescription number
    const finalBillNoInput = document.getElementById('final_bill_no');
    let patientTimeout;

    if (patientInput) {
        console.log('Patient input field found'); // Debug
        patientInput.addEventListener('input', function(e) {
            console.log('Input event triggered, value:', this.value); // Debug
            clearTimeout(patientTimeout);
            const search = this.value.trim();
            
            if (search.length < 2) {
                patientSuggestions.style.setProperty('display', 'none', 'important');
                return;
            }

            console.log('Searching for:', search); // Debug
            const routeUrl = '{{ route("money-receipt.api.search-patient") }}';
            const searchUrl = routeUrl + '?search=' + encodeURIComponent(search);
            console.log('Search URL:', searchUrl); // Debug
            console.log('Patient suggestions element:', patientSuggestions); // Debug

            patientTimeout = setTimeout(() => {
                console.log('Making fetch request...'); // Debug
                fetch(searchUrl, {
                    method: 'GET',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    credentials: 'same-origin'
                })
                    .then(r => {
                        console.log('Response status:', r.status); // Debug
                        // Always parse JSON, even for error responses
                        return r.json().then(data => {
                            return { ok: r.ok, status: r.status, data: data };
                        });
                    })
                    .then(response => {
                        console.log('Search results:', response); // Debug log
                        console.log('Patient suggestions element before update:', patientSuggestions); // Debug
                        console.log('Current display style:', patientSuggestions.style.display); // Debug
                        
                        // Check if response was successful
                        if (!response.ok) {
                            throw new Error((response.data && response.data.error) ? response.data.error : 'Network response was not ok: ' + response.status);
                        }
                        
                        const data = response.data;
                        if (data && data.data && Array.isArray(data.data) && data.data.length > 0) {
                            patientSuggestions.innerHTML = data.data.map(item => 
                                `<div class="autocomplete-suggestion" 
                                    data-patient-id="${item.id}" 
                                    data-patient-name="${item.patient_name || ''}"
                                    data-phone="${item.phone || ''}" 
                                    data-address="${item.address || ''}"
                                    data-age="${item.age || ''}"
                                    data-gender="${item.gender || ''}"
                                    data-marital="${item.marital_status || ''}"
                                    data-guardian="${item.guardian_name || ''}"
                                    data-area="${item.area || ''}"
                                    data-bill-type="${item.bill_type || ''}"
                                    data-bill-no="${item.bill_no || ''}"
                                    data-bill-id="${item.bill_id || ''}">
                                    ${item.display_text || ''}
                                </div>`
                            ).join('');
                            
                            // Force display with inline style and important
                            patientSuggestions.style.setProperty('display', 'block', 'important');
                            patientSuggestions.style.setProperty('visibility', 'visible', 'important');
                            patientSuggestions.style.setProperty('opacity', '1', 'important');
                            patientSuggestions.style.setProperty('z-index', '9999', 'important');
                            
                            console.log('Suggestions displayed:', data.data.length); // Debug
                            console.log('Display style after update:', patientSuggestions.style.display); // Debug
                            console.log('Suggestions HTML length:', patientSuggestions.innerHTML.length); // Debug
                        } else {
                            patientSuggestions.innerHTML = '<div class="autocomplete-suggestion" style="color: #999; padding: 10px;">No patients found</div>';
                            patientSuggestions.style.setProperty('display', 'block', 'important');
                            patientSuggestions.style.setProperty('visibility', 'visible', 'important');
                            console.log('No results found'); // Debug
                        }
                    })
                    .catch(err => {
                        console.error('Error searching patients:', err);
                        console.error('Error details:', err.message, err.stack);
                        // Show error in dropdown
                        patientSuggestions.innerHTML = '<div class="autocomplete-suggestion" style="color: #dc3545; padding: 10px;">Error: ' + (err.message || 'Unable to search patients') + '</div>';
                        patientSuggestions.style.setProperty('display', 'block', 'important');
                        patientSuggestions.style.setProperty('visibility', 'visible', 'important');
                        // Also show alert
                        if (err.message && err.message.includes('500')) {
                            alert('Server error (500). Please try again later or contact support.');
                        } else {
                            console.warn('Patient search error (non-fatal)', err.message);
                        }
                    });
            }, 300);
        });

        patientSuggestions.addEventListener('click', function(e) {
            if (e.target.classList.contains('autocomplete-suggestion')) {
                const patientId = e.target.getAttribute('data-patient-id');
                const patientName = e.target.getAttribute('data-patient-name');
                const phone = e.target.getAttribute('data-phone');
                const address = e.target.getAttribute('data-address');
                const billType = e.target.getAttribute('data-bill-type');
                const billNo = e.target.getAttribute('data-bill-no');
                const billId = e.target.getAttribute('data-bill-id');
                
                // Set patient info - show patient name along with IPD/OPD number
                let displayValue = patientName || '';
                if (billNo && patientName) {
                    displayValue = billNo + ' - ' + patientName;
                } else if (billNo) {
                    displayValue = billNo;
                }
                patientInput.value = displayValue;
                patientIdInput.value = patientId;
                document.getElementById('patient_phone').value = phone || '';
                document.getElementById('patient_address').value = address || '';
                document.getElementById('patient_age').value = e.target.getAttribute('data-age') || '';
                document.getElementById('patient_sex').value = e.target.getAttribute('data-gender') || '';
                document.getElementById('patient_marital').value = e.target.getAttribute('data-marital') || '';
                document.getElementById('patient_guardian').value = e.target.getAttribute('data-guardian') || '';
                document.getElementById('patient_area').value = e.target.getAttribute('data-area') || '';
                patientSuggestions.style.display = 'none';

                // Bind Final Bill / IPD-OPD to the selected search row (not latest admission by patient name).
                if (billType === 'IPD' && billId) {
                    ipdIdInput.value = billId;
                    opdIdInput.value = '';
                    finalBillNoInput.value = billNo || '';
                } else if (billType === 'OPD' && billId) {
                    opdIdInput.value = billId;
                    ipdIdInput.value = '';
                    finalBillNoInput.value = billNo || '';
                } else {
                    ipdIdInput.value = '';
                    opdIdInput.value = '';
                    finalBillNoInput.value = '';
                }

                if (patientId) {
                    const finalBillParams = new URLSearchParams({ patient_id: patientId });
                    if (billType && billId) {
                        finalBillParams.set('bill_type', billType);
                        finalBillParams.set('bill_id', billId);
                    }
                    fetch('{{ route("money-receipt.api.patient-final-bill") }}?' + finalBillParams.toString())
                        .then(r => {
                            if (!r.ok) {
                                console.error('Patient final bill response status:', r.status);
                            }
                            return r.json().catch(() => ({}));
                        })
                        .then(data => {
                            if (data.error) {
                                console.error('Patient final bill error:', data.error);
                                return;
                            }

                            // Keep selected IPD/OPD bill number; only fill from API when none selected.
                            if (billType === 'IPD' || billType === 'OPD') {
                                if (billNo) {
                                    finalBillNoInput.value = billNo;
                                } else if (data.final_bill_no) {
                                    finalBillNoInput.value = data.final_bill_no;
                                }
                                if (billType === 'IPD' && billId) {
                                    ipdIdInput.value = billId;
                                    opdIdInput.value = '';
                                    if (data.doctor_charges > 0) {
                                        document.getElementById('doctor_name').value = data.doctor_name || '';
                                        document.getElementById('doctor_charges').value = '₹ ' + parseFloat(data.doctor_charges).toFixed(2);
                                        document.getElementById('doctorChargesCard').style.display = 'block';
                                    } else {
                                        document.getElementById('doctorChargesCard').style.display = 'none';
                                    }
                                } else if (billType === 'OPD' && billId) {
                                    opdIdInput.value = billId;
                                    ipdIdInput.value = '';
                                    document.getElementById('doctorChargesCard').style.display = 'none';
                                }
                                updateCasePrescriptionNo();
                                loadSelectableBills();
                            } else if (data.final_bill_no) {
                                finalBillNoInput.value = data.final_bill_no;
                                if (data.bill_type === 'IPD' && data.bill_id) {
                                    ipdIdInput.value = data.bill_id;
                                    opdIdInput.value = '';
                                    if (data.doctor_charges > 0) {
                                        document.getElementById('doctor_name').value = data.doctor_name || '';
                                        document.getElementById('doctor_charges').value = '₹ ' + parseFloat(data.doctor_charges).toFixed(2);
                                        document.getElementById('doctorChargesCard').style.display = 'block';
                                    } else {
                                        document.getElementById('doctorChargesCard').style.display = 'none';
                                    }
                                } else if (data.bill_type === 'OPD' && data.bill_id) {
                                    opdIdInput.value = data.bill_id;
                                    ipdIdInput.value = '';
                                    document.getElementById('doctorChargesCard').style.display = 'none';
                                } else {
                                    document.getElementById('doctorChargesCard').style.display = 'none';
                                }
                                updateCasePrescriptionNo();
                                loadSelectableBills();
                            } else {
                                finalBillNoInput.value = '';
                                document.getElementById('doctorChargesCard').style.display = 'none';
                                updateCasePrescriptionNo();
                                loadSelectableBills();
                            }
                        })
                        .catch(err => {
                            console.error('Error fetching patient final bill:', err);
                            if (!(billType === 'IPD' || billType === 'OPD') || !billNo) {
                                finalBillNoInput.value = '';
                            }
                            document.getElementById('doctorChargesCard').style.display = 'none';
                            loadSelectableBills();
                        });
                }
            }
        });
    }

    // ---- Selectable bills (Pathology / Radiology / IPD charges) ----
    const selectableBillsCard = document.getElementById('selectableBillsCard');
    const selectableBillsBody = document.getElementById('selectableBillsBody');
    const selectableBillsEmpty = document.getElementById('selectableBillsEmpty');
    const selectableBillsTableWrap = document.getElementById('selectableBillsTableWrap');
    const selectableBillsSummary = document.getElementById('selectableBillsSummary');
    const selectAllBills = document.getElementById('select_all_bills');
    const collectFullAmount = document.getElementById('collect_full_amount');
    const adjustBillAmountsBtn = document.getElementById('adjustBillAmountsBtn');
    const allocationStatus = document.getElementById('allocationStatus');
    const collectFullAmountWrap = document.getElementById('collectFullAmountWrap');
    const receiptRemarks = document.getElementById('receipt_remarks');
    let selectableBillsCache = [];
    let amountLockedFromBills = false;
    let allocationConfirmed = true;
    let allocationCancelKeys = null;
    let billAllocationModal = null;
    let allocationApplied = false;
    let remarksTouched = false;

    function moneyFmt(n) {
        return '₹ ' + (parseFloat(n) || 0).toFixed(2);
    }

    function escapeHtml(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function syncCollectFullVisibility() {
        if (collectFullAmountWrap) {
            collectFullAmountWrap.style.display = isRefundReceipt() ? 'none' : '';
        }
        if (isRefundReceipt() && collectFullAmount) {
            collectFullAmount.checked = false;
        }
    }

    function selectedBillsArePartial() {
        if (!selectableBillsBody) return false;
        const checked = selectableBillsBody.querySelectorAll('input.bill-select-cb:checked');
        for (let i = 0; i < checked.length; i++) {
            const input = checked[i].closest('tr') ? checked[i].closest('tr').querySelector('input.bill-pay-amount') : null;
            const max = input ? (parseFloat(input.getAttribute('max')) || 0) : (parseFloat(checked[i].getAttribute('data-amount')) || 0);
            const value = input ? (parseFloat(input.value) || 0) : max;
            if (value + 0.009 < max) return true;
        }
        return false;
    }

    function syncRemarksFromSelection() {
        if (!receiptRemarks || remarksTouched || isRefundReceipt()) return;
        const checked = selectableBillsBody ? selectableBillsBody.querySelectorAll('input.bill-select-cb:checked') : [];
        if (!checked.length) return;
        receiptRemarks.value = selectedBillsArePartial() ? 'Partial Payment' : 'Full Payment';
    }

    function selectedBillAmountsAreValid() {
        if (!selectableBillsBody) return true;
        const checked = selectableBillsBody.querySelectorAll('input.bill-select-cb:checked');
        for (let i = 0; i < checked.length; i++) {
            const input = checked[i].closest('tr') ? checked[i].closest('tr').querySelector('input.bill-pay-amount') : null;
            const max = input ? (parseFloat(input.getAttribute('max')) || 0) : 0;
            const value = input ? (parseFloat(input.value) || 0) : 0;
            if (!input || value <= 0 || value - max > 0.009) {
                alert('Each selected bill needs a collect amount greater than zero and within its balance.');
                return false;
            }
        }
        return true;
    }

    function billTypeLabel(type) {
        if (type === 'pathology') return 'Pathology';
        if (type === 'radiology') return 'Radiology';
        if (type === 'ipd_charge') return 'IPD Charge';
        return type || '';
    }

    function billTypeBadgeClass(type) {
        if (type === 'pathology') return 'bg-primary';
        if (type === 'radiology') return 'bg-info text-dark';
        if (type === 'ipd_charge') return 'bg-secondary';
        return 'bg-light text-dark';
    }

    function isRefundReceipt() {
        return receiptTypeSelect && receiptTypeSelect.value === 'Refund';
    }

    function selectableAmountForRow(bill) {
        if (isRefundReceipt()) {
            if (bill.has_cancelled_tests) {
                return parseFloat(bill.refundable_amount) || 0;
            }
            // Refund only against amount already receipted for this bill.
            return parseFloat(bill.paid_amount) || 0;
        }
        // Pay only remaining balance.
        return parseFloat(bill.balance) || 0;
    }

    function updateSelectedBillsAmount(keepTypedAmount) {
        if (!selectableBillsBody || !amountInput) return;
        const checked = selectableBillsBody.querySelectorAll('input.bill-select-cb:checked');
        let total = 0;
        checked.forEach(function(cb) {
            const input = cb.closest('tr') ? cb.closest('tr').querySelector('input.bill-pay-amount') : null;
            const lineAmount = input ? (parseFloat(input.value) || 0) : (parseFloat(cb.getAttribute('data-amount')) || 0);
            total += lineAmount;
        });
        if (selectableBillsSummary) {
            selectableBillsSummary.textContent = checked.length
                ? (checked.length + ' bill(s) selected · ' + moneyFmt(total))
                : 'No bills selected';
        }
        if (checked.length > 0) {
            if (!keepTypedAmount) {
                amountInput.value = total.toFixed(2);
            }
            const singlePartial = selectedPartialPayInput();
            amountInput.readOnly = !singlePartial;
            amountLockedFromBills = true;
            if (amountHelp) {
                amountHelp.textContent = singlePartial
                    ? 'Enter the part-payment amount here, up to the selected bill balance.'
                    : 'Amount is the total allocated across the selected bills.';
            }
            if (adjustBillAmountsBtn) {
                adjustBillAmountsBtn.style.display = (!isRefundReceipt() && checked.length > 1) ? 'inline-block' : 'none';
            }
            if (allocationStatus) {
                if (isRefundReceipt()) {
                    allocationStatus.textContent = 'Refund amounts follow the selected bills.';
                } else if (checked.length > 1 && collectFullAmount && collectFullAmount.checked) {
                    allocationStatus.textContent = 'Full balance will be collected on every selected bill.';
                } else if (checked.length > 1 && allocationConfirmed) {
                    allocationStatus.textContent = 'Part-payment allocation applied. Use Adjust amounts to change it.';
                } else if (checked.length > 1) {
                    allocationStatus.textContent = 'Allocate the collect amount for each selected bill before saving.';
                } else if (checked.length === 1) {
                    allocationStatus.textContent = 'One bill selected. Enter a part amount if the patient is not paying the full balance.';
                } else {
                    allocationStatus.textContent = 'One bill: enter a part amount on Amount or Pay Amount. Two or more bills: allocate each bill in the popup, or tick Collect full amount to take every selected balance.';
                }
            }
            syncRemarksFromSelection();
            refreshPayAmountEditState();
            if (typeof updateFinalAmountDisplay === 'function') {
                updateFinalAmountDisplay();
            } else {
                const discount = parseFloat(discountInput?.value) || 0;
                const tds = parseFloat(tdsInput?.value) || 0;
                if (finalAmountDisplay) {
                    finalAmountDisplay.value = Math.max(0, total - discount - tds).toFixed(2);
                }
            }
        } else if (amountLockedFromBills) {
            amountLockedFromBills = false;
            amountInput.readOnly = false;
            if (amountHelp) {
                amountHelp.textContent = 'For one pathology or radiology bill, enter the part-payment amount here.';
            }
        }
        if (checked.length === 0 && adjustBillAmountsBtn) {
            adjustBillAmountsBtn.style.display = 'none';
        }
    }

    function selectedPartialPayInput() {
        if (!selectableBillsBody) return null;
        const checked = selectableBillsBody.querySelectorAll('input.bill-select-cb:checked');
        if (checked.length !== 1) return null;
        const key = checked[0].value || '';
        if (key.indexOf('pathology:') !== 0 && key.indexOf('radiology:') !== 0) return null;
        return checked[0].closest('tr') ? checked[0].closest('tr').querySelector('input.bill-pay-amount') : null;
    }

    function syncSingleBillPayAmountFromHeader() {
        const payInput = selectedPartialPayInput();
        if (!payInput || !amountInput || amountInput.readOnly) return;
        const max = parseFloat(payInput.getAttribute('max')) || 0;
        let value = parseFloat(amountInput.value) || 0;
        if (value > max) value = max;
        if (value < 0) value = 0;
        payInput.value = value ? value.toFixed(2) : '';
        updateSelectedBillsAmount();
    }

    function renderSelectableBills(bills) {
        selectableBillsCache = Array.isArray(bills) ? bills : [];
        if (!selectableBillsCard) return;

        selectableBillsCard.style.display = 'block';
        if (selectAllBills) selectAllBills.checked = false;
        if (collectFullAmount) collectFullAmount.checked = false;
        syncCollectFullVisibility();

        if (!selectableBillsCache.length) {
            if (selectableBillsEmpty) {
                selectableBillsEmpty.style.display = 'block';
                selectableBillsEmpty.textContent = 'No pathology / radiology / IPD charge bills found for this visit.';
            }
            if (selectableBillsTableWrap) selectableBillsTableWrap.style.display = 'none';
            if (selectableBillsBody) selectableBillsBody.innerHTML = '';
            updateSelectedBillsAmount();
            return;
        }

        if (selectableBillsEmpty) selectableBillsEmpty.style.display = 'none';
        if (selectableBillsTableWrap) selectableBillsTableWrap.style.display = 'block';

        const refund = isRefundReceipt();
        selectableBillsBody.innerHTML = selectableBillsCache.map(function(bill) {
            const amt = selectableAmountForRow(bill);
            const disabled = amt <= 0 ? 'disabled' : '';
            const tip = amt <= 0
                ? (refund ? 'Nothing to refund on this bill' : 'Already fully paid')
                : '';
            const partial = bill.type === 'pathology' || bill.type === 'radiology';
            const readonly = partial ? '' : 'readonly';
            return '<tr title="' + escapeHtml(tip) + '">' +
                '<td><input type="checkbox" class="form-check-input bill-select-cb" name="selected_bill_keys[]" value="' +
                    escapeHtml(bill.key) + '" data-amount="' + amt.toFixed(2) + '" ' + disabled + '></td>' +
                '<td><span class="badge ' + billTypeBadgeClass(bill.type) + '">' + billTypeLabel(bill.type) + '</span></td>' +
                '<td>' + escapeHtml(bill.bill_no || '') + '</td>' +
                '<td>' + escapeHtml(bill.date || '') + '</td>' +
                '<td>' + escapeHtml(bill.prescription_no || '—') + '</td>' +
                '<td style="max-width:260px;white-space:normal;">' + escapeHtml(bill.description || '') + '</td>' +
                '<td class="text-end">' + moneyFmt(bill.net_amount) + '</td>' +
                '<td class="text-end">' + moneyFmt(bill.paid_amount) + '</td>' +
                '<td class="text-end fw-semibold">' + moneyFmt(bill.balance) + '</td>' +
                '<td class="text-end"><input type="number" step="0.01" min="0.01" max="' + amt.toFixed(2) + '" class="form-control form-control-sm text-end bill-pay-amount" name="selected_bill_amounts[' + escapeHtml(bill.key) + ']" value="' + amt.toFixed(2) + '" ' + readonly + ' disabled></td>' +
                '</tr>';
        }).join('');

        selectableBillsBody.querySelectorAll('input.bill-select-cb').forEach(function(cb) {
            cb.addEventListener('change', function() {
                const previousKeys = checkedBillKeys().filter(function(key) { return key !== cb.value; });
                if (!cb.checked) previousKeys.push(cb.value);
                syncBillPayInput(cb);
                handleMultiBillSelection(previousKeys);
                updateSelectedBillsAmount();
                loadBillTests(cb);
            });
        });
        selectableBillsBody.querySelectorAll('input.bill-pay-amount').forEach(function(input) {
            input.addEventListener('input', function() {
                updateSelectedBillsAmount();
            });
            input.addEventListener('change', function() {
                clampBillPayInput(input);
                updateSelectedBillsAmount();
            });
        });
        allocationConfirmed = true;
        refreshPayAmountEditState();
        updateSelectedBillsAmount();
    }

    function syncBillPayInput(cb) {
        const input = cb.closest('tr') ? cb.closest('tr').querySelector('input.bill-pay-amount') : null;
        if (!input) return;
        input.disabled = !cb.checked || cb.disabled;
        if (cb.checked && (!input.value || parseFloat(input.value) <= 0)) {
            input.value = (parseFloat(cb.getAttribute('data-amount')) || 0).toFixed(2);
        }
    }

    function clampBillPayInput(input) {
        const max = parseFloat(input.getAttribute('max')) || 0;
        let value = parseFloat(input.value) || 0;
        if (value > max) value = max;
        if (value < 0) value = 0;
        input.value = value.toFixed(2);
    }

    function checkedBillKeys() {
        if (!selectableBillsBody) return [];
        return Array.from(selectableBillsBody.querySelectorAll('input.bill-select-cb:checked')).map(function(cb) {
            return cb.value;
        });
    }

    function billRowByKey(key) {
        if (!selectableBillsBody) return null;
        const cb = selectableBillsBody.querySelector('input.bill-select-cb[value="' + key + '"]');
        return cb ? cb.closest('tr') : null;
    }

    function allocationRequiredBeforeSave() {
        return !isRefundReceipt()
            && checkedBillKeys().length > 1
            && !(collectFullAmount && collectFullAmount.checked)
            && !allocationConfirmed;
    }

    function refreshPayAmountEditState() {
        if (!selectableBillsBody) return;
        const lockMulti = !isRefundReceipt() && checkedBillKeys().length > 1;
        selectableBillsBody.querySelectorAll('input.bill-select-cb').forEach(function(cb) {
            const input = cb.closest('tr') ? cb.closest('tr').querySelector('input.bill-pay-amount') : null;
            if (!input) return;
            const fullOnly = cb.value.indexOf('ipd_charge:') === 0;
            input.readOnly = fullOnly || lockMulti;
        });
    }

    function applyFullAmountToSelected() {
        if (!selectableBillsBody) return;
        selectableBillsBody.querySelectorAll('input.bill-select-cb:checked').forEach(function(cb) {
            const input = cb.closest('tr') ? cb.closest('tr').querySelector('input.bill-pay-amount') : null;
            if (!input) return;
            input.value = (parseFloat(cb.getAttribute('data-amount')) || 0).toFixed(2);
        });
        refreshPayAmountEditState();
    }

    function restoreBillSelection(keys) {
        const keep = {};
        (keys || []).forEach(function(key) { keep[key] = true; });
        selectableBillsBody.querySelectorAll('input.bill-select-cb').forEach(function(cb) {
            cb.checked = !!keep[cb.value] && !cb.disabled;
            syncBillPayInput(cb);
        });
        if (selectAllBills) selectAllBills.checked = false;
        allocationConfirmed = checkedBillKeys().length <= 1 || !!(collectFullAmount && collectFullAmount.checked);
        refreshPayAmountEditState();
        updateSelectedBillsAmount();
    }

    function handleMultiBillSelection(previousKeys) {
        if (isRefundReceipt()) {
            allocationConfirmed = true;
            refreshPayAmountEditState();
            return;
        }
        const count = checkedBillKeys().length;
        if (count <= 1) {
            allocationConfirmed = true;
            refreshPayAmountEditState();
            return;
        }
        if (collectFullAmount && collectFullAmount.checked) {
            applyFullAmountToSelected();
            allocationConfirmed = true;
            return;
        }
        allocationConfirmed = false;
        allocationCancelKeys = previousKeys || [];
        openBillAllocationModal(false);
    }

    function getBillAllocationModal() {
        const el = document.getElementById('billAllocationModal');
        if (!el || !window.bootstrap || !window.bootstrap.Modal) return null;
        if (!billAllocationModal) billAllocationModal = new window.bootstrap.Modal(el);
        return billAllocationModal;
    }

    function hideBillAllocationModal() {
        const modal = getBillAllocationModal();
        if (modal) modal.hide();
    }

    function openBillAllocationModal(keepCurrentOnCancel) {
        if (isRefundReceipt() || checkedBillKeys().length < 2) return;
        if (keepCurrentOnCancel) allocationCancelKeys = null;
        const body = document.getElementById('billAllocationBody');
        const errorBox = document.getElementById('billAllocationError');
        if (errorBox) {
            errorBox.style.display = 'none';
            errorBox.textContent = '';
        }
        if (!body) return;
        body.innerHTML = checkedBillKeys().map(function(key) {
            const bill = selectableBillsCache.find(function(row) { return row.key === key; }) || {};
            const row = billRowByKey(key);
            const payInput = row ? row.querySelector('input.bill-pay-amount') : null;
            const balance = payInput ? (parseFloat(payInput.getAttribute('max')) || 0) : (parseFloat(bill.balance) || 0);
            const current = payInput ? (parseFloat(payInput.value) || balance) : balance;
            const paid = parseFloat(bill.paid_amount) || 0;
            const fullOnly = key.indexOf('ipd_charge:') === 0;
            const remain = Math.max(0, balance - current);
            return '<tr data-key="' + escapeHtml(key) + '" data-balance="' + balance.toFixed(2) + '">' +
                '<td>' + escapeHtml(billTypeLabel(bill.type || key.split(':')[0])) + '</td>' +
                '<td>' + escapeHtml(bill.bill_no || key) + '</td>' +
                '<td>' + escapeHtml(bill.description || '—') + '</td>' +
                '<td class="text-end">' + moneyFmt(paid) + '</td>' +
                '<td class="text-end">' + moneyFmt(balance) + '</td>' +
                '<td class="text-end"><input type="number" step="0.01" min="0.01" max="' + balance.toFixed(2) + '" class="form-control form-control-sm text-end bill-allocation-amount" value="' + current.toFixed(2) + '" ' + (fullOnly ? 'readonly' : '') + '></td>' +
                '<td class="text-end bill-allocation-remain">' + moneyFmt(remain) + '</td>' +
                '<td class="text-end">' + (fullOnly ? '' : '<button type="button" class="btn btn-sm btn-outline-secondary bill-allocation-full">Full</button>') + '</td>' +
                '</tr>';
        }).join('');
        body.querySelectorAll('.bill-allocation-amount').forEach(function(input) {
            input.addEventListener('input', updateBillAllocationTotal);
            input.addEventListener('change', updateBillAllocationTotal);
        });
        body.querySelectorAll('.bill-allocation-full').forEach(function(btn) {
            btn.addEventListener('click', function() {
                const row = btn.closest('tr');
                const input = row ? row.querySelector('.bill-allocation-amount') : null;
                if (!input) return;
                input.value = (parseFloat(input.getAttribute('max')) || 0).toFixed(2);
                updateBillAllocationTotal();
            });
        });
        updateBillAllocationTotal();
        const modal = getBillAllocationModal();
        if (!modal) {
            alert('Unable to open the bill allocation popup. Refresh the page and try again.');
            return;
        }
        modal.show();
        const firstEditable = body.querySelector('.bill-allocation-amount:not([readonly])');
        if (firstEditable) firstEditable.focus();
    }

    function updateBillAllocationTotal() {
        let total = 0;
        let balanceTotal = 0;
        document.querySelectorAll('#billAllocationBody tr').forEach(function(row) {
            const input = row.querySelector('.bill-allocation-amount');
            const balance = parseFloat(row.getAttribute('data-balance')) || 0;
            let value = input ? (parseFloat(input.value) || 0) : 0;
            if (value > balance) value = balance;
            const remain = Math.max(0, balance - value);
            const remainEl = row.querySelector('.bill-allocation-remain');
            if (remainEl) remainEl.textContent = moneyFmt(remain);
            total += value;
            balanceTotal += balance;
        });
        const totalEl = document.getElementById('billAllocationTotal');
        const balanceEl = document.getElementById('billAllocationBalanceTotal');
        const remainTotalEl = document.getElementById('billAllocationRemainTotal');
        if (totalEl) totalEl.textContent = moneyFmt(total);
        if (balanceEl) balanceEl.textContent = moneyFmt(balanceTotal);
        if (remainTotalEl) remainTotalEl.textContent = moneyFmt(Math.max(0, balanceTotal - total));
    }

    function applyBillAllocationFromModal() {
        const errorBox = document.getElementById('billAllocationError');
        const rows = document.querySelectorAll('#billAllocationBody tr');
        for (let i = 0; i < rows.length; i++) {
            const key = rows[i].getAttribute('data-key');
            const input = rows[i].querySelector('.bill-allocation-amount');
            const max = parseFloat(input.getAttribute('max')) || 0;
            const value = parseFloat(input.value) || 0;
            if (value <= 0) {
                if (errorBox) {
                    errorBox.style.display = 'block';
                    errorBox.textContent = 'Each selected bill needs a collect amount greater than zero.';
                }
                return;
            }
            if (value - max > 0.009) {
                if (errorBox) {
                    errorBox.style.display = 'block';
                    errorBox.textContent = 'Collect amount cannot exceed the bill balance.';
                }
                return;
            }
            const row = billRowByKey(key);
            const payInput = row ? row.querySelector('input.bill-pay-amount') : null;
            if (payInput) payInput.value = value.toFixed(2);
        }
        allocationConfirmed = true;
        allocationApplied = true;
        if (collectFullAmount) collectFullAmount.checked = false;
        refreshPayAmountEditState();
        hideBillAllocationModal();
        updateSelectedBillsAmount();
    }

    function loadBillTests(cb) {
        const panel = document.getElementById('billTestsPanel');
        if (!panel || !cb.checked) return;
        const key = cb.value || '';
        const parts = key.split(':');
        if (parts.length !== 2 || (parts[0] !== 'pathology' && parts[0] !== 'radiology')) return;
        panel.style.display = 'block';
        panel.innerHTML = 'Loading tests…';
        fetch('{{ route("money-receipt.api.bill-tests") }}?type=' + encodeURIComponent(parts[0]) + '&bill_id=' + encodeURIComponent(parts[1]))
            .then(function(r) { return r.json(); })
            .then(function(payload) {
                const data = payload.data || {};
                const rows = (data.tests || []).map(function(test) {
                    const cancelled = !!test.cancelled;
                    const action = cancelled
                        ? '<span class="badge bg-danger">Cancelled</span>'
                        : (test.report_generated
                            ? '<span class="text-muted small">Report generated</span>'
                            : '<button type="button" class="btn btn-sm btn-outline-danger cancel-bill-test" data-type="' + parts[0] + '" data-report="' + test.report_id + '">Cancel test</button>');
                    return '<tr style="' + (cancelled ? 'background:#f8d7da;' : '') + '"><td>' + (test.name || '') + '</td><td class="text-end">' + moneyFmt(test.amount) + '</td><td>' + action + '</td></tr>';
                }).join('');
                panel.innerHTML = '<div class="d-flex justify-content-between mb-2"><strong>Bill tests</strong><span>Refundable after cancel: ' + moneyFmt(data.refundable_amount || 0) + '</span></div>' +
                    '<table class="table table-sm mb-0"><thead><tr><th>Test</th><th class="text-end">Amount</th><th>Cancel</th></tr></thead><tbody>' + rows + '</tbody></table>';
                panel.querySelectorAll('.cancel-bill-test').forEach(function(btn) {
                    btn.addEventListener('click', function() {
                        if (!confirm('Cancel this test? Cancel cannot be undone.')) return;
                        const type = btn.getAttribute('data-type');
                        const reportId = btn.getAttribute('data-report');
                        const url = type === 'radiology'
                            ? '{{ url("radiology/billing/reports") }}/' + reportId + '/cancel'
                            : '{{ url("pathology/billing/reports") }}/' + reportId + '/cancel';
                        fetch(url, {
                            method: 'POST',
                            headers: {
                                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest'
                            }
                        }).then(function(r) { return r.json().then(function(body) { return { ok: r.ok, body: body }; }); })
                        .then(function(result) {
                            if (!result.ok) {
                                alert((result.body && result.body.message) || 'Unable to cancel test.');
                                return;
                            }
                            loadSelectableBills();
                        }).catch(function() { alert('Unable to cancel test.'); });
                    });
                });
            })
            .catch(function() { panel.innerHTML = 'Unable to load bill tests.'; });
    }

    function loadSelectableBills() {
        const patientId = patientIdInput ? patientIdInput.value : '';
        const ipdId = ipdIdInput ? ipdIdInput.value : '';
        const opdId = opdIdInput ? opdIdInput.value : '';
        if (!patientId && !ipdId && !opdId) {
            if (selectableBillsCard) selectableBillsCard.style.display = 'none';
            return;
        }
        if (selectableBillsCard) selectableBillsCard.style.display = 'block';
        if (selectableBillsEmpty) {
            selectableBillsEmpty.style.display = 'block';
            selectableBillsEmpty.textContent = 'Loading bills…';
        }
        if (selectableBillsTableWrap) selectableBillsTableWrap.style.display = 'none';

        const params = new URLSearchParams();
        if (patientId) params.set('patient_id', patientId);
        if (ipdId) params.set('ipd_id', ipdId);
        if (opdId) params.set('opd_id', opdId);

        fetch('{{ route("money-receipt.api.selectable-bills") }}?' + params.toString())
            .then(function(r) { return r.json(); })
            .then(function(data) {
                renderSelectableBills(data.data || []);
            })
            .catch(function(err) {
                console.error('Selectable bills error', err);
                if (selectableBillsEmpty) {
                    selectableBillsEmpty.style.display = 'block';
                    selectableBillsEmpty.textContent = 'Unable to load bills.';
                }
            });
    }

    if (selectAllBills) {
        selectAllBills.addEventListener('change', function() {
            const previousKeys = checkedBillKeys();
            const on = selectAllBills.checked;
            selectableBillsBody.querySelectorAll('input.bill-select-cb:not(:disabled)').forEach(function(cb) {
                cb.checked = on;
                syncBillPayInput(cb);
            });
            handleMultiBillSelection(previousKeys);
            updateSelectedBillsAmount();
        });
    }

    if (collectFullAmount) {
        collectFullAmount.addEventListener('change', function() {
            if (isRefundReceipt()) return;
            if (collectFullAmount.checked) {
                applyFullAmountToSelected();
                allocationConfirmed = true;
                hideBillAllocationModal();
            } else if (checkedBillKeys().length > 1) {
                allocationConfirmed = false;
                openBillAllocationModal(true);
            }
            updateSelectedBillsAmount();
        });
    }

    if (adjustBillAmountsBtn) {
        adjustBillAmountsBtn.addEventListener('click', function() {
            openBillAllocationModal(true);
        });
    }

    const billAllocationApplyBtn = document.getElementById('billAllocationApplyBtn');
    const billAllocationFullBtn = document.getElementById('billAllocationFullBtn');
    const billAllocationModalEl = document.getElementById('billAllocationModal');
    if (billAllocationApplyBtn) {
        billAllocationApplyBtn.addEventListener('click', applyBillAllocationFromModal);
    }
    if (billAllocationFullBtn) {
        billAllocationFullBtn.addEventListener('click', function() {
            applyFullAmountToSelected();
            if (collectFullAmount) collectFullAmount.checked = true;
            allocationConfirmed = true;
            allocationApplied = true;
            hideBillAllocationModal();
            updateSelectedBillsAmount();
        });
    }
    if (billAllocationModalEl) {
        billAllocationModalEl.addEventListener('hidden.bs.modal', function() {
            if (allocationApplied) {
                allocationApplied = false;
                allocationCancelKeys = null;
                return;
            }
            if (allocationCancelKeys) {
                restoreBillSelection(allocationCancelKeys);
                allocationCancelKeys = null;
            }
        });
    }

    if (receiptRemarks) {
        receiptRemarks.addEventListener('change', function() {
            remarksTouched = true;
        });
    }

    const moneyReceiptResetBtn = document.getElementById('moneyReceiptResetBtn');
    if (moneyReceiptResetBtn && moneyReceiptForm) {
        moneyReceiptResetBtn.addEventListener('click', function() {
            moneyReceiptForm.reset();
            remarksTouched = false;
            allocationConfirmed = true;
            allocationCancelKeys = null;
            if (collectFullAmount) collectFullAmount.checked = false;
            loadSelectableBills();
            if (typeof updateFinalAmountDisplay === 'function') updateFinalAmountDisplay();
        });
    }

    if (receiptTypeSelect) {
        receiptTypeSelect.addEventListener('change', function() {
            syncCollectFullVisibility();
            if (selectableBillsCache.length) {
                renderSelectableBills(selectableBillsCache);
            }
        });
    }

    syncCollectFullVisibility();

    // Close suggestions when clicking outside
    document.addEventListener('click', function(e) {
        if (!e.target.closest('.autocomplete-container')) {
            patientSuggestions.style.setProperty('display', 'none', 'important');
        }
    });
    
    // Test function to manually show dropdown (for debugging)
    window.testShowDropdown = function() {
        if (patientSuggestions) {
            patientSuggestions.innerHTML = '<div class="autocomplete-suggestion" style="padding: 10px;">Test suggestion 1</div><div class="autocomplete-suggestion" style="padding: 10px;">Test suggestion 2</div>';
            patientSuggestions.style.setProperty('display', 'block', 'important');
            patientSuggestions.style.setProperty('visibility', 'visible', 'important');
            patientSuggestions.style.setProperty('opacity', '1', 'important');
            console.log('Test dropdown shown. Check if it\'s visible now.');
        }
    };
});
</script>

@endsection
