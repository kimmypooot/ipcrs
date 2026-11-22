<?php

namespace App\Http\Controllers;

use App\Support\Pcr\Export;
use App\Support\Pcr\FormList;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use ZipArchive;

/**
 * The group report: every form in a list (with its filters) as one zip of PDFs
 * or workbooks. Only what the person's own list shows, so it can never hand out
 * more than the list does.
 */
class FormReportController extends Controller
{
    /** More than this is a list to filter first, not a download to wait on. */
    private const LIMIT = 100;

    public function __invoke(Request $request, string $scope): Response
    {
        abort_unless(FormList::allowed($scope), 403);

        $filters = $request->validate(FormList::rules() + ['format' => ['required', 'in:pdf,xlsx']]);
        $forms = FormList::query($request->user(), $scope, $filters)->limit(self::LIMIT + 1)->get();

        if ($forms->isEmpty()) {
            return back()->with('error', 'There are no forms to put in a report.');
        }

        if ($forms->count() > self::LIMIT) {
            return back()->with('error', 'That is more than '.self::LIMIT.' forms. Filter the list (kind, status or year) first.');
        }

        $path = tempnam(sys_get_temp_dir(), 'ipcrs-report');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);

        foreach ($forms as $form) {
            $name = sprintf('%s-%d-%s.%s', $form->kind()->value, $form->id, str($form->owner->name)->slug(), $filters['format']);
            $zip->addFromString($name, $filters['format'] === 'pdf' ? Export::pdf($form, null) : Export::xlsx($form, null));
        }

        $zip->close();

        $label = ($filters['kind'] ?? 'forms').'-'.($filters['year'] ?? now()->year);

        return response()->download($path, "ipcrs-{$label}-{$filters['format']}.zip", ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }
}
