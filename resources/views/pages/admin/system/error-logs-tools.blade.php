<?php declare(strict_types=1);

use App\Resources\RouteNames;

/**
 * Кнопки шапки страницы просмотра файла лога.
 *
 * @var \App\Services\Logs\LogFile $file
 * @var bool $canDelete
 */
?>

<a href="{{ route(RouteNames::ADMIN_LOGS) }}"
   class="btn btn-default btn-sm text-nowrap">
    <i class="fa fa-arrow-left"></i> Назад к списку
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
