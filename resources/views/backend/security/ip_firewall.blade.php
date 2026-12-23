@extends('backend.layouts.app')

@section('content')
    <div class="aiz-titlebar text-left mt-2 mb-3">
        <h1 class="h3">{{ translate('IP Firewall') }}</h1>
        <p class="text-muted mb-0">
            {{ translate('Your IP') }}: <code>{{ $myIp }}</code>
            @if (!$allowlist->contains('ip', $myIp))
                <span class="text-danger ml-2">{{ translate('Not on the allowlist') }}</span>
            @endif
        </p>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <div class="row">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0 h6">{{ translate('Blocked now') }} ({{ $active->count() }})</h5>
                </div>
                <div class="card-body">
                    @if ($active->isEmpty())
                        <p class="text-muted mb-0">{{ translate('No IP is blocked.') }}</p>
                    @else
                        <div class="table-responsive">
                            <table class="table aiz-table mb-0">
                                <thead>
                                    <tr>
                                        <th>{{ translate('IP') }}</th>
                                        <th>{{ translate('Reason') }}</th>
                                        <th>{{ translate('Blocked at') }}</th>
                                        <th>{{ translate('Until') }}</th>
                                        <th class="text-right"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($active as $block)
                                        <tr>
                                            <td><code>{{ $block->ip }}</code></td>
                                            <td>{{ $block->reason }}<br><small class="text-muted">{{ $block->method }} {{ $block->path }}</small></td>
                                            <td>{{ $block->created_at->format('Y-m-d H:i') }}</td>
                                            <td>{{ $block->blocked_until->format('Y-m-d H:i') }}</td>
                                            <td class="text-right">
                                                <form action="{{ route('security.ip.unblock') }}" method="POST" class="d-inline">
                                                    @csrf
                                                    <input type="hidden" name="ip" value="{{ $block->ip }}">
                                                    <button type="submit" class="btn btn-soft-primary btn-sm">{{ translate('Unblock') }}</button>
                                                </form>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0 h6">{{ translate('Block history') }}</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table aiz-table mb-0">
                            <thead>
                                <tr>
                                    <th>{{ translate('IP') }}</th>
                                    <th>{{ translate('Reason') }}</th>
                                    <th>{{ translate('Blocked at') }}</th>
                                    <th>{{ translate('Status') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($history as $block)
                                    <tr>
                                        <td><code>{{ $block->ip }}</code></td>
                                        <td>{{ $block->reason }}</td>
                                        <td>{{ $block->created_at->format('Y-m-d H:i') }}</td>
                                        <td>
                                            @if ($block->unblocked_at)
                                                {{ translate('Unblocked') }} {{ $block->unblocked_at->format('Y-m-d H:i') }}
                                                <br><small class="text-muted">{{ $block->unblocked_by }}</small>
                                            @elseif ($block->isActive())
                                                <span class="badge badge-inline badge-danger">{{ translate('Active') }}</span>
                                            @else
                                                {{ translate('Expired') }}
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="text-muted">{{ translate('Nothing yet.') }}</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="aiz-pagination mt-3">{{ $history->links() }}</div>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0 h6">{{ translate('Allowlist') }}</h5>
                </div>
                <div class="card-body">
                    <p class="text-muted fs-13">{{ translate('These addresses are never rate limited or blocked. Add your own IP so you cannot lock yourself out.') }}</p>
                    <form action="{{ route('security.ip.allow') }}" method="POST" class="mb-4">
                        @csrf
                        <div class="form-group">
                            <label>{{ translate('IP address or CIDR range') }}</label>
                            <input type="text" name="ip" class="form-control" value="{{ old('ip', $myIp) }}" required maxlength="64">
                        </div>
                        <div class="form-group">
                            <label>{{ translate('Note') }}</label>
                            <input type="text" name="note" class="form-control" value="{{ old('note') }}" maxlength="150" placeholder="{{ translate('e.g. Shop office') }}">
                        </div>
                        <button type="submit" class="btn btn-primary">{{ translate('Add to allowlist') }}</button>
                    </form>

                    <table class="table aiz-table mb-0">
                        <tbody>
                            @forelse ($allowlist as $allow)
                                <tr>
                                    <td><code>{{ $allow->ip }}</code><br><small class="text-muted">{{ $allow->note }}</small></td>
                                    <td class="text-right">
                                        <form action="{{ route('security.ip.disallow', $allow) }}" method="POST" class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-soft-danger btn-sm" onclick="return confirm('{{ translate('Remove from the allowlist?') }}')">{{ translate('Remove') }}</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td class="text-muted">{{ translate('The allowlist is empty.') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card">
                <div class="card-body fs-13">
                    <strong>{{ translate('Locked out?') }}</strong>
                    <p class="mb-0 mt-1">{{ translate('On the server run') }}: <code>php artisan security:unblock YOUR_IP --allow</code></p>
                </div>
            </div>
        </div>
    </div>
@endsection
