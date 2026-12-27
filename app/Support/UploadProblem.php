<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;

/**
 * Sagt in Worten, warum ein Upload nicht angekommen ist. Ohne das meldet die
 * Prüfung nur „Datei fehlt", obwohl die Datei ausgewählt war.
 */
final class UploadProblem
{
    /** null: Unter diesem Feld ist mindestens eine brauchbare Datei angekommen. */
    public static function in(Request $request, string $field): ?string
    {
        $files = array_filter(Arr::wrap($request->file($field)));
        $broken = array_filter($files, fn (UploadedFile $file) => ! $file->isValid());

        if ($files !== [] && $broken === []) {
            return null;
        }

        // Fürs Protokoll nur Fehlernummern und Einstellungen, keine Dateinamen.
        Log::warning('Upload nicht angekommen', [
            'field' => $field,
            'errors' => array_values(array_map(fn (UploadedFile $file) => $file->getError(), $broken)),
            'content_length' => $request->server('CONTENT_LENGTH'),
            'file_uploads' => ini_get('file_uploads'),
            'upload_max_filesize' => ini_get('upload_max_filesize'),
            'upload_tmp_dir' => ini_get('upload_tmp_dir'),
        ]);

        if (! filter_var(ini_get('file_uploads'), FILTER_VALIDATE_BOOLEAN)) {
            return 'Der Server nimmt gerade keine Dateien an (PHP-Einstellung file_uploads ist aus). Das liegt nicht an deiner Datei.';
        }

        foreach ($broken as $file) {
            return match ($file->getError()) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Die Datei ist größer, als der Server annimmt (höchstens '.ini_get('upload_max_filesize').').',
                UPLOAD_ERR_PARTIAL => 'Die Datei kam nur zum Teil an. Bitte noch einmal versuchen, am besten mit stabiler Verbindung.',
                UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION => 'Der Server konnte die Datei nicht ablegen (Fehler '.$file->getError().'). Das liegt nicht an deiner Datei.',
                default => 'Die Datei ist nicht angekommen (Fehler '.$file->getError().').',
            };
        }

        return 'Beim Server ist keine Datei angekommen. Liegt die Datei in iCloud, öffne sie zuerst einmal in der App Dateien, damit sie auf dem Gerät geladen ist, und wähle sie dann erneut aus.';
    }
}
