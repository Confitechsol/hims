<style>
    @page {
        size: A4;
        margin: 160px 32px 55px;
    }

    body {
        margin: 0;
        padding: 0;
        color: #202b38;
        font-family: DejaVu Sans, sans-serif;
        font-size: 12px;
        @if ($includeHeader || $includeFooter)
        background-image: url("{{ public_path('assets/images/body.webp') }}");
        background-repeat: no-repeat;
        background-position: center;
        background-size: 100% 100%;
        @endif
    }

    .header {
        position: fixed;
        top: -160px;
        left: -32px;
        right: -32px;
        height: 130px;
    }

    .header img {
        width: 100%;
        height: 130px;
    }

    .footer {
        position: fixed;
        bottom: -45px;
        left: -32px;
        right: -32px;
        height: 45px;
    }

   

    .footer img {
        width: 100%;
        height: 45px;
    }

    .title-row {
        color: #23445f;
        font-size: 19px;
        text-align: center;
        vertical-align: middle;
        background: #e7eef3;
    }

    table {
        width: 100%;
        border-collapse: collapse;
        table-layout: fixed;
        background: #fff;
    }

    th,
    td {
        padding: 5px 6px;
        border: 1px solid #d5dee5;
        text-align: left;
        vertical-align: top;
        font-size: 11px;
        line-height: 1.35;
    }

    th {
        width: 17%;
        background: #f1f5f8;
        font-weight: bold;
    }

    td {
        width: 33%;
    }

</style>

@if ($includeHeader)
    <div class="header">
        <img src="{{ public_path('assets/images/header.webp') }}" alt="">
    </div>
@endif

@if ($includeFooter)
    <div class="footer">
        <img src="{{ public_path('assets/images/samaritan_letterhead_footer.webp') }}" alt="">
    </div>
@endif

<table>
    <tbody>
        <tr>
            <th colspan="4" class="title-row">OPD PATIENT</th>
        </tr>
        <tr>
            <th>OPD No.</th>
            <td>{{ $opd->opd_no ?: '-' }}</td>
            <th>Patient Name</th>
            <td>{{ optional($opd->patient)->patient_name ?? '-' }}</td>
        </tr>
        <tr>
            <th>Age</th>
            <td>
                {{ optional($opd->patient)->age !== null ? optional($opd->patient)->age . ' Year' : '-' }}
            </td>
            <th>Gender</th>
            <td>{{ optional($opd->patient)->gender ?? '-' }}</td>
        </tr>
        <tr>
            <th>Mobile No.</th>
            <td>{{ optional($opd->patient)->mobileno ?? '-' }}</td>
            <th>Appointment Date</th>
            <td>
                {{ $opd->appointment_date ? \Carbon\Carbon::parse($opd->appointment_date)->format('d-M-Y H:i') : '-' }}
            </td>
        </tr>
        <tr>
            <th>Address</th>
            <td colspan="3">{{ optional($opd->patient)->address ?? '-' }}</td>
        </tr>
        <tr>
            <th>Case Type</th>
            <td>{{ $opd->case_type ?: '-' }}</td>
            <th>Department</th>
           <td>{{ optional($opd->patient)->department_name ?? '-' }}</td>
        </tr>
        @if ($showDoctorDetails)
            @php
                $doctor = $opd->doctor;
                $designation = optional(optional($doctor)->staffDesignation)->designation
                    ?: optional(optional($doctor)->getRelationValue('designation'))->designation
                    ?: optional($doctor)->getAttribute('designation');
                $doctorDepartment = optional(optional($doctor)->department)->department_name;
                $doctorDetails = array_filter([
                    optional($doctor)->name,
                    $designation ? '(' . $designation . ')' : null,
                    $doctorDepartment ? '(Department: ' . $doctorDepartment . ')' : null,
                    optional($doctor)->registration_no
                        ? '(Doctor Registration No.: ' . $doctor->registration_no . ')'
                        : null,
                ]);
            @endphp
            <tr>
                <th>Consultant Doctor</th>
                <td colspan="3">{{ $doctorDetails ? implode(' ', $doctorDetails) : '-' }}</td>
            </tr>
        @endif
    </tbody>
</table>
<div class="footer-note">Note: Registration is valid for one month.</div>
