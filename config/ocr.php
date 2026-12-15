<?php

return [
    'executable' => env('TESSERACT_PATH'),
    'executables' => [
        'windows_x64' => base_path('bin/tesseract/windows-x64/tesseract.exe'),
        'linux_x64' => base_path('bin/tesseract/linux-x86_64/tesseract'),
        'linux_arm64' => base_path('bin/tesseract/linux-arm64/tesseract'),
        'darwin' => base_path('bin/tesseract/macos/tesseract'),
    ],
    'tessdata_dir' => env('TESSERACT_TESSDATA_DIR', storage_path('app/tessdata')),
    'languages' => env('TESSERACT_LANGS', 'spa+eng'),
    'psm' => (int) env('TESSERACT_PSM', 3),
    'oem' => (int) env('TESSERACT_OEM', 3),
    'max_image_kb' => (int) env('OCR_MAX_IMAGE_KB', 8192),
];
