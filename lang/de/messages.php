<?php

declare(strict_types=1);

return [
    'title' => 'Flipbooks',
    'description' => 'Status aller PDF-Flipbooks, Umwandlung neu starten.',
    'intro' => 'PDFs werden beim Hochladen oder Ersetzen automatisch in eine Blätteransicht umgewandelt. Hier sehen Sie den Stand und können die Umwandlung bei Bedarf neu starten.',
    'tools_missing' => 'Auf dem Server fehlen die poppler-utils (pdftoppm), daher können keine Flipbooks erzeugt werden. Bitte die Entwicklung informieren: sudo apt install poppler-utils',
    'empty' => 'Noch keine PDFs vorhanden.',
    'file' => 'Datei',
    'status' => 'Status',
    'pages' => 'Seiten',
    'accessibility' => 'Barrierefreiheit',
    'action' => 'Aktion',
    'container' => 'Container: :name',
    'ready' => 'Bereit',
    'processing' => 'Wird verarbeitet … Seite :progress von :total',
    'queued' => 'In Warteschlange',
    'outdated' => 'Datei geändert',
    'interrupted' => 'Abgebrochen',
    'update_on_view' => 'Wird beim nächsten Aufruf einer Seite mit diesem PDF neu umgewandelt, alternativ „Neu erzeugen“ nutzen.',
    'update_manually' => 'Mit „Neu erzeugen“ erneut umwandeln.',
    'failed' => 'Fehler',
    'none' => 'Noch nicht erzeugt',
    'tagged' => 'Getaggtes PDF',
    'untagged' => 'Nicht getaggt',
    'untagged_hint' => 'Für volle Barrierefreiheit als PDF/UA exportieren.',
    'regenerate' => 'Neu erzeugen',
    'started' => 'Umwandlung gestartet: :file',
];
