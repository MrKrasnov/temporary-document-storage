<?php

namespace App\Http\Controllers;

use App\Actions\DeleteDocument;
use App\Actions\StoreDocument;
use App\Http\Requests\StoreDocumentRequest;
use App\Http\Resources\DocumentResource;
use App\Models\Document;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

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
            'retentionLabel' => Document::retentionLabel(),
        ]);
    }

    public function store(StoreDocumentRequest $request, StoreDocument $store): JsonResponse
    {
        $document = $store->handle($request->file('file'));

        return (new DocumentResource($document))
            ->response()
            ->setStatusCode(201);
    }

    public function destroy(Document $document, DeleteDocument $delete): RedirectResponse
    {
        $delete->handle($document);

        return redirect()->route('documents.index');
    }
}
