<?php declare(strict_types=1);

use App\Resources\Views\SectionNames;

/**
 * Текстовый лог: показывается конец файла.
 *
 * @var \App\Services\Logs\LogFile $file
 * @var string $title
 * @var string $content
 * @var bool $canDelete
 */
?>

@extends('layouts.admin-layout')

@section(SectionNames::TITLE, 'Просмотр лога')

@section(SectionNames::CONTENT)
    <div class="container-fluid">
        <div class="row">
            <div class="col-12">
                <x-admin.card>
                    <x-slot:header>
                        <x-admin.card-header>
                            <x-slot:title>
                                <h3 class="card-title m-0">{{ $title }}: {{ $file->name }}</h3>
                            </x-slot:title>
                            <x-slot:tools>
                                @include('pages.admin.system.error-logs-tools')
                            </x-slot:tools>
                        </x-admin.card-header>
                    </x-slot:header>

                    @if(strlen($content) < $file->size)
                        <p class="text-muted">
                            Файл большой ({{ number_format($file->size / 1024, 0, ',', ' ') }} КБ) — показан только его конец.
                        </p>
                    @endif

                    @if(trim($content) === '')
                        <div class="text-center">Файл пуст</div>
                    @else
                        <x-shared.preformatted class="bg-light p-4 rounded overflow-auto">{{ $content }}</x-shared.preformatted>
                    @endif
                </x-admin.card>
            </div>
        </div>
    </div>
@endsection
