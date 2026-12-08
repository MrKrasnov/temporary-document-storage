import $ from 'jquery';

$(function () {
    const $form = $('#upload-document-form');

    if ($form.length === 0) {
        return;
    }

    const $modal = $('#upload-document');
    const $error = $('#upload-document-error');
    const $submit = $form.find('[type="submit"]');
    const submitLabel = $submit.text();

    $modal.on('hidden.bs.modal', function () {
        $form.trigger('reset');
        $error.addClass('d-none').empty();
        $submit.prop('disabled', false).text(submitLabel);
    });

    $form.on('submit', function (event) {
        event.preventDefault();

        $error.addClass('d-none').empty();
        $submit.prop('disabled', true).text('Uploading…');

        $.ajax({
            url: $form.attr('action'),
            method: 'POST',
            data: new FormData($form.get(0)),
            processData: false,
            contentType: false,
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
            },
        }).done(function () {
            window.location.reload();
        }).fail(function (xhr) {
            const fileErrors = xhr.responseJSON && xhr.responseJSON.errors && xhr.responseJSON.errors.file;
            const message = (fileErrors && fileErrors[0])
                || (xhr.responseJSON && xhr.responseJSON.message)
                || 'The file could not be uploaded.';

            $error.text(message).removeClass('d-none');
            $submit.prop('disabled', false).text(submitLabel);
        });
    });
});
