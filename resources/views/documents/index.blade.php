@extends('layouts.app')

@section('title', 'Uploaded files')

@section('content')
    <h1 class="h3">Uploaded files</h1>
    <p class="text-body-secondary">PDF and DOCX files are kept for 24 hours.</p>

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
                        <th scope="col">Size</th>
                        <th scope="col">Uploaded</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($documents as $document)
                        <tr>
                            <td>{{ $document->original_name }}</td>
                            <td><code class="text-body">{{ $document->path }}</code></td>
                            <td>{{ $document->formattedSize() }}</td>
                            <td>{{ $document->created_at->format('Y-m-d H:i') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{ $documents->links() }}
    @endif
@endsection
