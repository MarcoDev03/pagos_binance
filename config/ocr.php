<?php

return [
    'executable' => env('TESSERACT_PATH', 'C:\\Program Files\\Tesseract-OCR\\tesseract.exe'),
    'tessdata_dir' => env('TESSERACT_TESSDATA_DIR', storage_path('app/tessdata')),
    'languages' => env('TESSERACT_LANGS', 'spa+eng'),
    'psm' => (int) env('TESSERACT_PSM', 3),
    'oem' => (int) env('TESSERACT_OEM', 3),
    'max_image_kb' => (int) env('OCR_MAX_IMAGE_KB', 8192),
];
