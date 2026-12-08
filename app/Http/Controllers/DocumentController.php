<?php

namespace App\Http\Controllers;

use App\Models\Document;
use Illuminate\Contracts\View\View;

class DocumentController extends Controller
{
    public function index(): View
    {
        $documents = Document::query()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15);

        return view('documents.index', [
            'documents' => $documents,
        ]);
    }
}
