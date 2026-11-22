<?php

namespace App\Http\Controllers;

use App\Models\PcrForm;
use App\Support\Pcr\Export;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Downloads a form as the printed sheet: a PDF or an Excel workbook.
 */
class FormExportController extends Controller
{
    public function __invoke(Request $request, PcrForm $form, string $format): Response
    {
        $section = in_array($request->query('section'), ['target', 'accomplishment'], true) ? $request->query('section') : null;
        $name = "{$form->kind()->value}-{$form->id}".($section === 'target' ? '-targets' : '');

        if ($format === 'pdf') {
            return response(Export::pdf($form, $section), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => "attachment; filename=\"{$name}.pdf\"",
            ]);
        }

        return response(Export::xlsx($form, $section), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$name}.xlsx\"",
        ]);
    }
}
