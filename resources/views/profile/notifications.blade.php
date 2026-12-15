@extends('layouts.app')

@section('title', 'Preferensi Notifikasi')
@section('subtitle', 'Pilih jenis dan kanal notifikasi')

@section('content')
    <div class="page-head">
        <div>
            <h2>Preferensi Notifikasi</h2>
            <p>Notifikasi in-app selalu tersedia di pusat notifikasi; email dapat dimatikan per jenis.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('profile.edit') }}" class="btn btn-secondary">Kembali ke Profil</a>
            <a href="{{ route('notifications.index') }}" class="btn btn-secondary">Pusat Notifikasi</a>
        </div>
    </div>

    <form method="POST" action="{{ route('profile.notifications.update') }}">
        @csrf
        @method('PUT')

        <div class="card">
            <div class="table-wrap">
                <table class="data">
                    <thead>
                        <tr>
                            <th scope="col">Jenis Notifikasi</th>
                            @foreach ($channels as $channelKey => $channelLabel)
                                <th scope="col" style="width:140px">{{ $channelLabel }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($types as $typeKey => $typeLabel)
                            <tr>
                                <td class="cell-title">{{ $typeLabel }}</td>
                                @foreach ($channels as $channelKey => $channelLabel)
                                    <td>
                                        <label class="checkbox">
                                            <input type="checkbox" name="preferences[{{ $typeKey }}][{{ $channelKey }}]" value="1" @checked($user->wantsNotification($typeKey, $channelKey))>
                                            Aktif
                                        </label>
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-body">
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Simpan Preferensi</button>
                </div>
            </div>
        </div>
    </form>
@endsection
