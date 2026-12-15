# Tesseract OCR Engine (Bundled by Platform)

- `windows-x64/tesseract.exe` + runtime DLLs (34 files, Tesseract v5.5.3 x86_64): ready for Windows servers without requiring a global installation.
- `linux-x86_64/tesseract`: optional Linux x86_64 executable matching the hosting Linux distribution/GLIBC (set `chmod +x bin/tesseract/linux-x86_64/tesseract` after uploading). Windows `.exe` binaries cannot execute on Linux.
- `linux-arm64/tesseract`: optional Linux ARM64 executable (`chmod +x`).
- Language models (`spa.traineddata`, `eng.traineddata`): stored in `storage/app/tessdata`.

If no bundled executable matches the hosting OS/architecture (for example, Linux shared/cloud hosting without a distro-compatible binary in `linux-x86_64/`), Laravel automatically falls back to a system `tesseract` binary in `PATH` (`/usr/bin/tesseract`, `/usr/local/bin/tesseract`, etc.) or the `TESSERACT_PATH` environment variable.
