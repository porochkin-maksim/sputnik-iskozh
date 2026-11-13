<?php declare(strict_types=1);

use App\Resources\RouteNames;
use App\Resources\Views\SectionNames;

/**
 * @var array<int, array{type: string, title: string, files: \App\Services\Logs\LogFile[]}> $groups
 * @var bool $canDelete
 */
?>

@extends('layouts.admin-layout')

@section(SectionNames::TITLE, 'Журнал логов')

@section(SectionNames::CONTENT)
    <div class="container-fluid">
        @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif

        @forelse($groups as $group)
            <div class="row mb-3">
                <div class="col-12">
                    <x-admin.card>
                        <x-slot:header>
                            <x-admin.card-header>
                                <x-slot:title>
                                    <h3 class="card-title m-0">
                                        {{ $group['title'] }}
                                        <small class="text-muted">— {{ count($group['files']) }} шт.</small>
                                    </h3>
                                </x-slot:title>
                                @if($canDelete)
                                    <x-slot:tools>
                                        <form action="{{ route(RouteNames::ADMIN_LOGS_DESTROY_TYPE, ['type' => $group['type']]) }}"
                                              method="POST"
                                              class="d-inline"
                                              onsubmit="return confirm('Удалить все файлы раздела «{{ $group['title'] }}»?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-danger btn-sm text-nowrap">
                                                <i class="fa fa-trash"></i> Удалить все
                                            </button>
                                        </form>
                                    </x-slot:tools>
                                @endif
                            </x-admin.card-header>
                        </x-slot:header>

                        <div class="table-responsive">
                            <table class="table table-bordered table-hover m-0">
                                <thead>
                                <tr>
                                    <th>Имя файла</th>
                                    <th>Размер</th>
                                    <th>Дата изменения</th>
                                    <th>Действия</th>
                                </tr>
                                </thead>
                                <tbody>
                                @foreach($group['files'] as $file)
                                    <tr>
                                        <td>{{ $file->name }}</td>
                                        <td class="text-nowrap">{{ number_format($file->size / 1024, 2, ',', ' ') }} КБ</td>
                                        <td class="text-nowrap">{{ date('d.m.Y H:i:s', $file->modifiedAt) }}</td>
                                        <td class="text-nowrap">
                                            <a href="{{ route(RouteNames::ADMIN_LOGS_SHOW, ['type' => $file->type, 'filename' => $file->name]) }}"
                                               class="btn btn-primary btn-sm text-nowrap">
                                                <i class="fa fa-eye"></i> Просмотр
                                            </a>
                                            @if($canDelete)
                                                <form action="{{ route(RouteNames::ADMIN_LOGS_DESTROY, ['type' => $file->type, 'filename' => $file->name]) }}"
                                                      method="POST"
                                                      class="d-inline"
                                                      onsubmit="return confirm('Удалить файл {{ $file->name }}?')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-danger btn-sm text-nowrap">
                                                        <i class="fa fa-trash"></i> Удалить
                                                    </button>
                                                </form>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    </x-admin.card>
                </div>
            </div>
        @empty
            <x-admin.card>
                <div class="text-center">Файлы логов не найдены</div>
            </x-admin.card>
        @endforelse
    </div>
@endsection
