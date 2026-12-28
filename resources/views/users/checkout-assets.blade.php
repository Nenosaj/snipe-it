@extends('layouts/default')

@section('title')
    Manage Assets &mdash; {{ $user->first_name }} {{ $user->last_name }} &mdash; {{ config('app.name') }}
@stop

@section('header_right')
    <a href="{{ route('users.show', $user->id) }}" class="btn btn-default">
        <i class="fas fa-arrow-left"></i> Back to {{ $user->first_name }} {{ $user->last_name }}
    </a>
@stop

@section('content')

<div class="row">
    <div class="col-md-12">

        {{-- Flash messages --}}
        @if (session('success'))
            <div class="alert alert-success alert-dismissible">
                <button type="button" class="close" data-dismiss="alert">&times;</button>
                <i class="fas fa-check-circle"></i> {{ session('success') }}
            </div>
        @endif
        @if (session('warning'))
            <div class="alert alert-warning alert-dismissible">
                <button type="button" class="close" data-dismiss="alert">&times;</button>
                <i class="fas fa-exclamation-triangle"></i> {{ session('warning') }}
            </div>
        @endif
        @if (session('error'))
            <div class="alert alert-danger alert-dismissible">
                <button type="button" class="close" data-dismiss="alert">&times;</button>
                <i class="fas fa-times-circle"></i> {{ session('error') }}
            </div>
        @endif

        {{-- Page header --}}
        <div class="box box-default">
            <div class="box-header with-border">
                <h3 class="box-title">
                    <i class="fas fa-user"></i>
                    Manage Assets for <strong>{{ $user->first_name }} {{ $user->last_name }}</strong>
                </h3>
            </div>
            <div class="box-body" style="padding-bottom:0;">
                <ul class="nav nav-tabs" id="manage-tabs">
                    <li class="active">
                        <a href="#tab-checkout" data-toggle="tab">
                            <i class="fas fa-sign-out-alt"></i>
                            Checkout
                            <span class="badge bg-green">{{ $availableAssets->count() }}</span>
                        </a>
                    </li>
                    <li>
                        <a href="#tab-checkin" data-toggle="tab">
                            <i class="fas fa-sign-in-alt"></i>
                            Check In
                            <span class="badge bg-red">{{ $assignedAssets->count() }}</span>
                        </a>
                    </li>
                </ul>
            </div>
        </div>

        <div class="tab-content" style="margin-top: -1px;">

            {{-- ====================== CHECKOUT TAB ====================== --}}
            <div class="tab-pane active" id="tab-checkout">
                <div class="box box-success">
                    <div class="box-header with-border">
                        <h3 class="box-title">
                            <i class="fas fa-sign-out-alt"></i>
                            Checkout Assets to <strong>{{ $user->first_name }} {{ $user->last_name }}</strong>
                        </h3>
                    </div>

                    <form action="{{ route('users.checkout-assets.store', $user->id) }}" method="POST" id="checkout-form">
                        {{ csrf_field() }}

                        <div class="box-body">

                            {{-- Note & date --}}
                            <div class="row" style="margin-bottom: 16px;">
                                <div class="col-md-3">
                                    <label for="checkout_at">Checkout Date</label>
                                    <input type="date" name="checkout_at" id="checkout_at"
                                           class="form-control"
                                           value="{{ date('Y-m-d') }}">
                                </div>
                                <div class="col-md-9">
                                    <label for="note">Note <small class="text-muted">(optional)</small></label>
                                    <input type="text" name="note" id="note"
                                           class="form-control"
                                           placeholder="e.g. Issued on first day of work">
                                </div>
                            </div>

                            {{-- Search & select controls --}}
                            <div class="row" style="margin-bottom: 10px;">
                                <div class="col-md-5">
                                    <input type="text" id="checkout-search"
                                           class="form-control"
                                           placeholder="🔍 Search by tag, name, serial, model, category…">
                                </div>
                                <div class="col-md-7 text-right" style="padding-top:6px;">
                                    <button type="button" class="btn btn-xs btn-default" onclick="selectAllVisible('checkout')">
                                        <i class="fas fa-check-square"></i> Select All
                                    </button>
                                    <button type="button" class="btn btn-xs btn-default" onclick="deselectAll('checkout')">
                                        <i class="fas fa-square"></i> Deselect All
                                    </button>
                                    <span class="text-muted" style="margin-left:10px;">
                                        <span id="checkout-count">0</span> selected
                                    </span>
                                </div>
                            </div>

                            @if ($availableAssets->isEmpty())
                                <div class="callout callout-info">
                                    <p><i class="fas fa-info-circle"></i> No available assets right now. All assets are either already assigned or not in a deployable status.</p>
                                </div>
                            @else
                                <div class="table-responsive">
                                    <table class="table table-striped table-hover" id="checkout-table">
                                        <thead>
                                            <tr>
                                                <th style="width:40px;">
                                                    <input type="checkbox" id="checkout-header-cb" title="Toggle all visible">
                                                </th>
                                                <th>Asset Tag</th>
                                                <th>Name</th>
                                                <th>Category</th>
                                                <th>Model</th>
                                                <th>Serial</th>
                                                <th>Location</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($availableAssets as $asset)
                                                <tr class="checkout-row"
                                                    data-search="{{ strtolower($asset->asset_tag . ' ' . $asset->name . ' ' . $asset->serial . ' ' . optional($asset->model)->name . ' ' . optional(optional($asset->model)->category)->name) }}">
                                                    <td>
                                                        <input type="checkbox"
                                                               class="checkout-cb"
                                                               name="asset_ids[]"
                                                               value="{{ $asset->id }}">
                                                    </td>
                                                    <td><strong>{{ $asset->asset_tag }}</strong></td>
                                                    <td>{{ $asset->name ?? '—' }}</td>
                                                    <td>{{ optional(optional($asset->model)->category)->name ?? '—' }}</td>
                                                    <td>{{ optional($asset->model)->name ?? '—' }}</td>
                                                    <td><code>{{ $asset->serial ?? '—' }}</code></td>
                                                    <td>{{ optional($asset->location)->name ?? '—' }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif

                        </div>{{-- /.box-body --}}

                        @if ($availableAssets->isNotEmpty())
                            <div class="box-footer">
                                <button type="submit" class="btn btn-success" id="checkout-submit-btn" disabled>
                                    <i class="fas fa-sign-out-alt"></i> Checkout Selected Assets
                                </button>
                                <span class="text-muted" style="margin-left:12px;" id="checkout-hint">Select at least one asset.</span>
                            </div>
                        @endif

                    </form>
                </div>
            </div>{{-- /#tab-checkout --}}


            {{-- ====================== CHECK-IN TAB ====================== --}}
            <div class="tab-pane" id="tab-checkin">
                <div class="box box-danger">
                    <div class="box-header with-border">
                        <h3 class="box-title">
                            <i class="fas fa-sign-in-alt"></i>
                            Check In Assets from <strong>{{ $user->first_name }} {{ $user->last_name }}</strong>
                        </h3>
                    </div>

                    <form action="{{ route('users.checkin-assets.store', $user->id) }}" method="POST" id="checkin-form">
                        {{ csrf_field() }}

                        <div class="box-body">

                            {{-- Note --}}
                            <div class="row" style="margin-bottom:16px;">
                                <div class="col-md-12">
                                    <label for="checkin_note">Note <small class="text-muted">(optional)</small></label>
                                    <input type="text" name="checkin_note" id="checkin_note"
                                           class="form-control"
                                           placeholder="e.g. Returned — employee resigned">
                                </div>
                            </div>

                            {{-- Search & controls --}}
                            <div class="row" style="margin-bottom:10px;">
                                <div class="col-md-5">
                                    <input type="text" id="checkin-search"
                                           class="form-control"
                                           placeholder="🔍 Search by tag, name, serial, model, category…">
                                </div>
                                <div class="col-md-7 text-right" style="padding-top:6px;">
                                    <button type="button" class="btn btn-xs btn-default" onclick="selectAllVisible('checkin')">
                                        <i class="fas fa-check-square"></i> Select All
                                    </button>
                                    <button type="button" class="btn btn-xs btn-default" onclick="deselectAll('checkin')">
                                        <i class="fas fa-square"></i> Deselect All
                                    </button>
                                    <span class="text-muted" style="margin-left:10px;">
                                        <span id="checkin-count">0</span> selected
                                    </span>
                                </div>
                            </div>

                            @if ($assignedAssets->isEmpty())
                                <div class="callout callout-info">
                                    <p><i class="fas fa-info-circle"></i> {{ $user->first_name }} {{ $user->last_name }} has no assets assigned right now.</p>
                                </div>
                            @else
                                <div class="table-responsive">
                                    <table class="table table-striped table-hover" id="checkin-table">
                                        <thead>
                                            <tr>
                                                <th style="width:40px;">
                                                    <input type="checkbox" id="checkin-header-cb" title="Toggle all visible">
                                                </th>
                                                <th>Asset Tag</th>
                                                <th>Name</th>
                                                <th>Category</th>
                                                <th>Model</th>
                                                <th>Serial</th>
                                                <th>Location</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($assignedAssets as $asset)
                                                <tr class="checkin-row"
                                                    data-search="{{ strtolower($asset->asset_tag . ' ' . $asset->name . ' ' . $asset->serial . ' ' . optional($asset->model)->name . ' ' . optional(optional($asset->model)->category)->name) }}">
                                                    <td>
                                                        <input type="checkbox"
                                                               class="checkin-cb"
                                                               name="checkin_asset_ids[]"
                                                               value="{{ $asset->id }}">
                                                    </td>
                                                    <td><strong>{{ $asset->asset_tag }}</strong></td>
                                                    <td>{{ $asset->name ?? '—' }}</td>
                                                    <td>{{ optional(optional($asset->model)->category)->name ?? '—' }}</td>
                                                    <td>{{ optional($asset->model)->name ?? '—' }}</td>
                                                    <td><code>{{ $asset->serial ?? '—' }}</code></td>
                                                    <td>{{ optional($asset->location)->name ?? '—' }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif

                        </div>{{-- /.box-body --}}

                        @if ($assignedAssets->isNotEmpty())
                            <div class="box-footer">
                                <button type="submit" class="btn btn-danger" id="checkin-submit-btn" disabled>
                                    <i class="fas fa-sign-in-alt"></i> Check In Selected Assets
                                </button>
                                <span class="text-muted" style="margin-left:12px;" id="checkin-hint">Select at least one asset.</span>
                            </div>
                        @endif

                    </form>
                </div>
            </div>{{-- /#tab-checkin --}}

        </div>{{-- /.tab-content --}}

    </div>
</div>

@stop

@push('js')
<script nonce="{{ csrf_token() }}">
$(document).ready(function () {

    function updateCount(type) {
        var n = $('.' + type + '-cb:checked').length;
        $('#' + type + '-count').text(n);
        $('#' + type + '-submit-btn').prop('disabled', n === 0);
        var name = '{{ $user->first_name }} {{ $user->last_name }}';
        if (type === 'checkout') {
            $('#checkout-hint').text(n === 0 ? 'Select at least one asset.' : n + ' asset(s) will be checked out to ' + name + '.');
        } else {
            $('#checkin-hint').text(n === 0 ? 'Select at least one asset.' : n + ' asset(s) will be checked in from ' + name + '.');
        }
    }

    // Event delegation — fires correctly after full DOM load
    $(document).on('change', '.checkout-cb', function () { updateCount('checkout'); });
    $(document).on('change', '.checkin-cb',  function () { updateCount('checkin');  });

    // Header "toggle all visible" checkboxes
    $(document).on('change', '#checkout-header-cb', function () {
        $('.checkout-row:visible .checkout-cb').prop('checked', this.checked);
        updateCount('checkout');
    });
    $(document).on('change', '#checkin-header-cb', function () {
        $('.checkin-row:visible .checkin-cb').prop('checked', this.checked);
        updateCount('checkin');
    });

    // Global helpers for Select All / Deselect All buttons
    window.selectAllVisible = function (type) {
        $('.' + type + '-row:visible .' + type + '-cb').prop('checked', true);
        updateCount(type);
    };
    window.deselectAll = function (type) {
        $('.' + type + '-cb').prop('checked', false);
        $('#' + type + '-header-cb').prop('checked', false);
        updateCount(type);
    };

    // Live search / filter
    $('#checkout-search').on('input', function () {
        var q = $(this).val().toLowerCase().trim();
        $('.checkout-row').each(function () {
            $(this).toggle(!q || $(this).data('search').indexOf(q) !== -1);
        });
    });
    $('#checkin-search').on('input', function () {
        var q = $(this).val().toLowerCase().trim();
        $('.checkin-row').each(function () {
            $(this).toggle(!q || $(this).data('search').indexOf(q) !== -1);
        });
    });

    // Confirm before large batch submits
    $('#checkout-form').on('submit', function () {
        var n = $('.checkout-cb:checked').length;
        if (n > 10) {
            return confirm('Check out ' + n + ' assets to {{ $user->first_name }} {{ $user->last_name }}?');
        }
    });
    $('#checkin-form').on('submit', function () {
        var n = $('.checkin-cb:checked').length;
        if (n > 1) {
            return confirm('Check in ' + n + ' assets from {{ $user->first_name }} {{ $user->last_name }}?');
        }
    });

    // Restore active tab if returning after a form submit
    if (window.location.hash === '#tab-checkin' || '{{ session("active_tab") }}' === 'checkin') {
        $('#manage-tabs a[href="#tab-checkin"]').tab('show');
    }

});
</script>
@endpush
