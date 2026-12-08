@extends('layouts.app')

@section('title', 'Uploaded files')

@section('content')
    <div class="d-flex justify-content-between align-items-start gap-3 mb-4">
        <div>
            <h1 class="h3">Uploaded files</h1>
            <p class="text-body-secondary mb-0">PDF and DOCX files are kept for {{ $retentionLabel }}.</p>
        </div>

        <button type="button" class="btn btn-primary fs-4 lh-1 px-3" data-bs-toggle="modal" data-bs-target="#upload-document" aria-label="Upload a file">+</button>
    </div>

    @if ($documents->isEmpty())
        <div class="alert alert-secondary mb-0" role="status">
            No files have been uploaded yet.
        </div>
    @else
        <div class="table-responsive">
            <table class="table table-striped align-middle text-nowrap">
                <thead>
                    <tr>
                        <th scope="col">Name</th>
                        <th scope="col">Path</th>
                        <th scope="col">Time left</th>
                        <th scope="col">Size</th>
                        <th scope="col">Uploaded</th>
                        <th scope="col"><span class="visually-hidden">Delete</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($documents as $document)
                        <tr>
                            <td>{{ $document->original_name }}</td>
                            <td><code class="text-body">{{ $document->path }}</code></td>
                            <td>{{ $document->timeRemaining() }}</td>
                            <td>{{ $document->formattedSize() }}</td>
                            <td>{{ $document->created_at->format('Y-m-d H:i') }}</td>
                            <td class="text-end">
                                <form method="POST" action="{{ route('documents.destroy', $document) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-outline-danger lh-1 px-3" aria-label="Delete {{ $document->original_name }}">-</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{ $documents->links() }}
    @endif

    <div class="modal fade" id="upload-document" tabindex="-1" aria-labelledby="upload-document-label" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form id="upload-document-form" action="{{ route('documents.store') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <div class="modal-header">
                        <h2 class="modal-title h5" id="upload-document-label">Upload a file</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <label for="document-file" class="form-label">PDF or DOCX, up to 10 MB</label>
                        <input id="document-file" class="form-control" type="file" name="file" accept=".pdf,.docx,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document" required>
                        <div id="upload-document-error" class="alert alert-danger d-none mt-3 mb-0" role="alert"></div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Upload</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
