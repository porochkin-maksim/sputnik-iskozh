<?php declare(strict_types=1);

namespace App\Http\Controllers\Admin\System;

use App\Http\Controllers\Controller;
use App\Resources\RouteNames;
use App\Services\Logs\LogFile;
use App\Services\Logs\LogFileStorage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use lc;

/**
 * Журнал логов: файлы всех типов из storage/logs.
 * Смотреть может любой, у кого есть доступ в админку; удалять — только суперадмин.
 */
class ErrorLogsController extends Controller
{
    public function __construct(
        private readonly LogFileStorage $storage,
    )
    {
    }

    public function index(): View
    {
        $groups = [];
        foreach ($this->storage->filesByType() as $type => $files) {
            $groups[] = [
                'type'  => $type,
                'title' => $this->storage->title($type),
                'files' => $files,
            ];
        }

        return view('pages.admin.system.error-logs-index', [
            'groups'    => $groups,
            'canDelete' => $this->canDelete(),
        ]);
    }

    public function show(string $type, string $filename): View
    {
        $file    = $this->findOrFail($type, $filename);
        $entries = $this->storage->jsonEntries($file);

        if ($entries === null) {
            return view('pages.admin.system.error-logs-text', [
                'file'      => $file,
                'title'     => $this->storage->title($type),
                'content'   => $this->storage->tail($file),
                'canDelete' => $this->canDelete(),
            ]);
        }

        // Свежие записи первыми; ключ — номер записи в файле, по нему открываются подробности
        return view('pages.admin.system.error-logs-show', [
            'file'      => $file,
            'title'     => $this->storage->title($type),
            'entries'   => array_reverse($entries, true),
            'canDelete' => $this->canDelete(),
        ]);
    }

    public function details(string $type, string $filename, int $index): View
    {
        $file    = $this->findOrFail($type, $filename);
        $entries = $this->storage->jsonEntries($file) ?? [];

        if ( ! isset($entries[$index])) {
            abort(404);
        }

        return view('pages.admin.system.error-logs-details', [
            'file'  => $file,
            'entry' => $entries[$index],
            'index' => $index,
        ]);
    }

    public function destroy(string $type, string $filename): RedirectResponse
    {
        $this->authorizeDelete();

        $this->storage->delete($this->findOrFail($type, $filename));

        return redirect()
            ->route(RouteNames::ADMIN_LOGS)
            ->with('success', "Файл {$filename} удалён")
        ;
    }

    public function destroyType(string $type): RedirectResponse
    {
        $this->authorizeDelete();

        if ( ! $this->storage->hasType($type)) {
            abort(404);
        }

        $deleted = $this->storage->deleteAll($type);

        return redirect()
            ->route(RouteNames::ADMIN_LOGS)
            ->with('success', sprintf('Удалено файлов: %d (%s)', $deleted, $this->storage->title($type)))
        ;
    }

    private function findOrFail(string $type, string $filename): LogFile
    {
        return $this->storage->find($type, $filename) ?? abort(404);
    }

    private function canDelete(): bool
    {
        return lc::roleDecorator()->isSuperAdmin();
    }

    private function authorizeDelete(): void
    {
        if ( ! $this->canDelete()) {
            abort(403);
        }
    }
}
