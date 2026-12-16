{{--
    FILE PURPOSE
    File   : resources/views/shipments/summary.blade.php
    Feature: Shipments
    Purpose: Printable one-page shipment summary sheet.
--}}

<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>{{ $ship['reference_no'] }} {{ __('Shipment Summary | AstraTrack') }}</title>
    <style>
        * {
            box-sizing: border-box
        }

        body {
            margin: 0;
            background: #f0f3fa;
            color: #1e2f4d;
            font: 14px/1.5 "Fira Sans", system-ui, Arial, sans-serif
        }

        .toolbar {
            position: sticky;
            top: 0;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            padding: 14px max(20px, calc((100% - 1050px)/2));
            background: #fff;
            border-bottom: 1px solid #dfe3e9
        }

        .toolbar a,
        .toolbar button {
            padding: 9px 15px;
            border: 1px solid #c1c9d5;
            border-radius: 8px;
            background: #fff;
            color: #1e2f4d;
            text-decoration: none;
            font: inherit;
            cursor: pointer
        }

        .toolbar .primary {
            background: #1e2f4d;
            color: #fff;
            border-color: #1e2f4d
        }

        .sheet {
            max-width: 1050px;
            margin: 28px auto;
            padding: 38px;
            background: #fff;
            border: 1px solid #e3e7ed;
            border-radius: 14px;
            box-shadow: 0 8px 28px #1e2f4d12
        }

        .head {
            display: flex;
            justify-content: space-between;
            gap: 24px;
            padding-bottom: 24px;
            border-bottom: 2px solid #1e2f4d
        }

        .brand {
            font-size: 13px;
            font-weight: 700;
            letter-spacing: .12em;
            text-transform: uppercase;
            color: #395886
        }

        .head h1 {
            margin: 5px 0 0;
            font-size: 28px
        }

        .status {
            align-self: flex-start;
            padding: 7px 12px;
            border-radius: 20px;
            background: #e7ecf8;
            font-weight: 600
        }

        .sub {
            margin-top: 4px;
            color: #60728f
        }

        .grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 18px 24px
        }

        .section {
            margin-top: 24px
        }

        .section h2 {
            margin: 0 0 14px;
            font-size: 17px;
            border-bottom: 1px solid #e7eaef;
            padding-bottom: 9px
        }

        .field {
            min-width: 0
        }

        .field dt {
            font-size: 12px;
            color: #6a7d9c
        }

        .field dd {
            margin: 3px 0 0;
            overflow-wrap: anywhere;
            font-weight: 500
        }

        .two {
            grid-template-columns: repeat(2, minmax(0, 1fr))
        }

        .table {
            width: 100%;
            border-collapse: collapse
        }

        .table th,
        .table td {
            text-align: left;
            padding: 9px 10px;
            border-bottom: 1px solid #e9ecf1;
            vertical-align: top
        }

        .table th {
            background: #f0f3fa;
            font-size: 12px
        }

        .timeline {
            display: grid;
            gap: 12px
        }

        .event {
            padding-left: 14px;
            border-left: 2px solid #bed2ee
        }

        .event strong {
            display: block
        }

        .event small {
            color: #6a7d9c
        }

        .empty {
            color: #7284a1
        }

        .footer {
            margin-top: 26px;
            padding-top: 12px;
            border-top: 1px solid #e7eaef;
            color: #6a7d9c;
            font-size: 12px
        }

        @media(max-width:700px) {
            .sheet {
                margin: 10px;
                padding: 20px;
                border-radius: 0
            }

            .grid,
            .two {
                grid-template-columns: repeat(2, minmax(0, 1fr))
            }

            .head h1 {
                font-size: 23px
            }
        }

        @media(max-width:460px) {

            .grid,
            .two {
                grid-template-columns: 1fr
            }

            .head {
                flex-direction: column;
                gap: 10px
            }

            .toolbar {
                padding: 10px
            }

            .toolbar a,
            .toolbar button {
                flex: 1;
                text-align: center
            }
        }

        @media print {
            @page {
                size: A4;
                margin: 14mm
            }

            body {
                background: #fff;
                font-size: 10pt
            }

            .toolbar {
                display: none
            }

            .sheet {
                max-width: none;
                margin: 0;
                padding: 0;
                border: 0;
                border-radius: 0;
                box-shadow: none
            }

            .section {
                break-inside: avoid
            }

            .head {
                break-inside: avoid
            }

            .table th {
                background: #f0f3fa !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact
            }
        }
    </style>
</head>

<body>
    <nav class="toolbar"><a href="shipment_view.php?id={{ $id }}">{{ __('Back to shipment') }}</a><button class="primary"
            onclick="window.print()">{{ __('Print / Save PDF') }}</button></nav>
    <main class="sheet">
        <header class="head">
            <div>
                <div class="brand">{{ __('AstraTrack · Shipment Summary') }}</div>
                <h1>{{ $ship['reference_no'] }}</h1>
                <p class="sub">{{ ucfirst($ship['transaction_type']) }} · {{ ucfirst($ship['mode']) }} · {{ __('Created') }}
                    {{ $formatDate($ship['created_at']) }}</p>
            </div><span class="status">{{ $ship['current_status'] }}{{ $ship['archived_at'] ? ' · Archived' : '' }}</span>
        </header>
        <section class="section">
            <h2>{{ __('Shipment and Client') }}</h2>
            <dl class="grid">
                {{ $summaryRows(['Client' => $ship['client_name'], 'Assigned Staff' => $ship['staff_name'] ?: __('Unassigned'), 'Client Contact' => $ship['contact_person'], 'Client Email' => $ship['client_email'], 'Client Phone' => $ship['client_phone'], 'Shipment Remarks' => $ship['remarks']]) }}
            </dl>
        </section>
        <section class="section">
            <h2>{{ __('Key Dates') }}</h2>
            <dl class="grid two">
                {{ $summaryRows(['Estimated Arrival' => $formatDate($ship['eta_date']), 'First Free Day' => $formatDate($ship['first_free_day']), 'Delivery Due' => $formatDate($ship['delivery_due_date']), 'Actual Arrival' => $formatDate($ship['actual_arrival_date'])]) }}
            </dl>
        </section>
        <section class="section">
            <h2>{{ __('Cargo and Route') }}</h2>
            <dl class="grid">
                {{ $summaryRows(['B/L or AWB' => $ship['bl_awb_no'], 'Shipper' => $ship['shipper_name'], 'Consignee' => $ship['consignee_name'], 'Vessel / Flight' => $ship['vessel_or_flight'], 'Port of Loading' => $ship['port_of_loading'], 'Port of Discharge' => $ship['port_of_discharge'], 'HS Code' => $ship['hs_code'], 'Incoterm' => $ship['incoterm'], 'Packages' => $ship['total_packages'], 'Gross Weight (kg)' => $ship['total_gross_weight'], 'Measurement (CBM)' => $ship['measurement_cbm']]) }}
            </dl>
        </section>
        <section class="section">
            <h2>{{ __('Invoice and Values') }}</h2>
            <dl class="grid">
                {{ $summaryRows(['Invoice No.' => $ship['invoice_no'], 'Currency' => $ship['currency'], 'Invoice Value' => $ship['invoice_value'], 'Freight Amount' => $ship['freight_amount'], 'FOB Value' => $ship['fob_value']]) }}
            </dl>
        </section>
        <section class="section">
            <h2>Containers ({{ count($containers) }})</h2>
            @if ($containers)
                <table class="table">
                    <thead>
                        <tr>
                            <th>{{ __('Container No.') }}</th>
                            <th>{{ __('Size / Type') }}</th>
                            <th>{{ __('Seal No.') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($containers as $row)
                            <tr>
                                <td>{{ $row['container_no'] }}</td>
                                <td>{{ $row['size_type'] ?: '—' }}</td>
                                <td>{{ $row['seal_no'] ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
            </table>@else<p class="empty">{{ __('No containers recorded.') }}</p>
            @endif
        </section>
        <section class="section">
            <h2>{{ __('Customs Processing') }}</h2>
            <dl class="grid">
                {{ $summaryRows(['Entry No.' => $customs['entry_no'] ?? null, 'Declaration Type' => $customs['declaration_type'] ?? null, 'Lodgement Date' => $formatDate($customs['lodgement_date'] ?? null), 'Assessment' => $customs['assessment_status'] ?? null, 'Duties and Taxes' => $customs['duties_taxes_amount'] ?? null, 'Duties Paid' => $formatDate($customs['duties_paid_date'] ?? null), 'Clearance Date' => $formatDate($customs['clearance_date'] ?? null), 'Examination Lane' => $customs['examination_lane'] ?? null, 'Remarks' => $customs['customs_remarks'] ?? null]) }}
            </dl>
        </section>
        <section class="section">
            <h2>{{ __('Delivery') }}</h2>
            <dl class="grid">
                {{ $summaryRows(['Status' => $delivery['status'] ?? null, 'Scheduled Date' => $formatDate($delivery['scheduled_date'] ?? null), 'Scheduled Time' => $delivery['scheduled_time'] ?? null, 'Trucker' => $delivery['trucker'] ?? null, 'Driver' => $delivery['driver_name'] ?? null, 'Plate No.' => $delivery['plate_no'] ?? null, 'Delivery Address' => $delivery['delivery_address'] ?? null, 'Receiving Contact' => $delivery['receiving_contact'] ?? null, 'Delivered Date' => $formatDate($delivery['delivered_date'] ?? null)]) }}
            </dl>
        </section>
        <section class="section">
            <h2>Documents ({{ count($documents) }})</h2>
            @if ($documents)
                <table class="table">
                    <thead>
                        <tr>
                            <th>{{ __('Type') }}</th>
                            <th>{{ __('File') }}</th>
                            <th>{{ __('Uploaded') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($documents as $row)
                            <tr>
                                <td>{{ $row['doc_type'] }}</td>
                                <td>{{ basename($row['file_path']) }}</td>
                                <td>{{ $formatDateTime($row['uploaded_at']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
            </table>@else<p class="empty">{{ __('No documents uploaded.') }}</p>
            @endif
        </section>
        <section class="section">
            <h2>{{ __('Billing') }}</h2>
            @if ($billings)
                <table class="table">
                    <thead>
                        <tr>
                            <th>{{ __('Billing No.') }}</th>
                            <th>{{ __('Billing Date') }}</th>
                            <th>{{ __('Due Date') }}</th>
                            <th>{{ __('Amount') }}</th>
                            <th>{{ __('Status') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($billings as $row)
                            <tr>
                                <td>{{ $row['billing_no'] }}</td>
                                <td>{{ $formatDate($row['billing_date']) }}</td>
                                <td>{{ $formatDate($row['due_date']) }}</td>
                                <td>{{ number_format((float) $row['total_amount'], 2) }}</td>
                                <td>{{ ucfirst($row['payment_status']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
            </table>@else<p class="empty">{{ __('No billing record linked.') }}</p>
            @endif
        </section>
        <section class="section">
            <h2>{{ __('Status History') }}</h2>
            @if ($timeline)
                <div class="timeline">
                    @foreach ($timeline as $event)
                        <div class="event">
                            <strong>{{ $event['stage'] }}</strong><small>{{ $formatDateTime($event['updated_at']) }}</small>
                            @if ($event['remarks'])
                                <div>{{ $event['remarks'] }}</div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @else<p class="empty">{{ __('No status history recorded.') }}</p>
            @endif
        </section>
        <footer class="footer">{{ __('Printed from AstraTrack by') }} {{ $fullName }} · {{ date('M d, Y g:i A') }}</footer>
    </main>
</body>

</html>
