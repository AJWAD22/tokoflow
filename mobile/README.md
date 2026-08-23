# TokoFlow Mobile

Aplikasi Android Flutter untuk TokoFlow POS.

## Menjalankan di Android Emulator

Pastikan backend Laravel aktif pada port 8000, lalu:

```powershell
cd D:\Project\pos\mobile
flutter pub get
flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000/api
```

## Verifikasi dan build

```powershell
flutter analyze
flutter test
flutter build apk --debug --dart-define=API_BASE_URL=http://10.0.2.2:8000/api
```

APK debug tersedia di `build/app/outputs/flutter-apk/app-debug.apk`.

Logo utama berada di `assets/images/tokoflow_logo.png`. Launcher Android memakai
resource density-specific dan adaptive icon di `android/app/src/main/res`.
