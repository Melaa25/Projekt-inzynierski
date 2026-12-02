import 'dart:io';
import 'dart:typed_data';

import 'package:file_picker/file_picker.dart';
import 'package:file_saver/file_saver.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:path_provider/path_provider.dart';
import 'package:share_plus/share_plus.dart';

import '../../components/forms/form_cards.dart';
import '../../core/di/injection_container.dart';
import '../../services/auth_service.dart';
import '../../services/backup_service.dart';
import '../auth/login_view.dart';

class BackupView extends StatefulWidget {
  const BackupView({super.key});

  @override
  State<BackupView> createState() => _BackupViewState();
}

class _BackupViewState extends State<BackupView> {
  bool _isExporting = false;
  bool _isImporting = false;

  Future<void> _export() async {
    setState(() => _isExporting = true);

    final result = await getIt<BackupService>().exportDatabase();

    if (!mounted) return;
    setState(() => _isExporting = false);

    await result.fold(
      (error) async {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error)));
      },
      (bytes) async {
        final now = DateTime.now();
        final date =
            '${now.year}_${now.month.toString().padLeft(2, '0')}_${now.day.toString().padLeft(2, '0')}';
        await _saveFile(bytes, 'kopia_bazy_$date');
      },
    );
  }

  Future<void> _saveFile(List<int> bytes, String fileName) async {
    try {
      if (kIsWeb) {
        // W przegladarce plik trafia do folderu Pobrane.
        await FileSaver.instance.saveFile(
          name: fileName,
          bytes: Uint8List.fromList(bytes),
          fileExtension: 'json',
          mimeType: MimeType.json,
        );

        if (!mounted) return;
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Kopia bazy została pobrana')),
        );
        return;
      }

      final dir = await getTemporaryDirectory();
      final file = File('${dir.path}/$fileName.json');
      await file.writeAsBytes(bytes, flush: true);

      await Share.shareXFiles(
        [XFile(file.path)],
        text: 'Kopia bazy danych systemu magazynowego',
      );
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('Nie udało się zapisać pliku: $e')),
      );
    }
  }

  Future<void> _import() async {
    final picked = await FilePicker.platform.pickFiles(
      type: FileType.any,
      withData: true,
    );

    if (picked == null || picked.files.single.bytes == null) {
      return;
    }

    final file = picked.files.single;

    if (!mounted) return;

    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Zastąpić całą bazę?'),
        content: Text(
          'Wszystkie obecne dane (konta, lokalizacje, materiały, partie i historia ruchów) '
          'zostaną usunięte i zastąpione danymi z pliku "${file.name}".\n\n'
          'Po imporcie wszyscy użytkownicy zostaną wylogowani. Zalogujesz się kontem '
          'administratora zapisanym w kopii.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(context).pop(false),
            child: const Text('Anuluj'),
          ),
          FilledButton(
            onPressed: () => Navigator.of(context).pop(true),
            child: const Text('Importuj'),
          ),
        ],
      ),
    );

    if (confirmed != true) return;

    setState(() => _isImporting = true);

    final result = await getIt<BackupService>().importDatabase(file.bytes!);

    if (!mounted) return;
    setState(() => _isImporting = false);

    await result.fold(
      (error) async {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error)));
      },
      (message) async {
        await showDialog<void>(
          context: context,
          barrierDismissible: false,
          builder: (context) => AlertDialog(
            title: const Text('Import zakończony'),
            content: Text(message),
            actions: [
              FilledButton(
                onPressed: () => Navigator.of(context).pop(),
                child: const Text('Przejdź do logowania'),
              ),
            ],
          ),
        );

        // Token zostal usuniety na serwerze, wiec czyscimy tez sesje w aplikacji.
        await getIt<AuthService>().logout();

        if (!mounted) return;
        Navigator.of(context).pushAndRemoveUntil(
          MaterialPageRoute<void>(builder: (_) => const LoginView()),
          (_) => false,
        );
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    final isBusy = _isExporting || _isImporting;

    return Scaffold(
      appBar: AppBar(title: const Text('Kopia bazy danych')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          const FormHeaderCard(
            icon: Icons.storage_rounded,
            title: 'Kopia bazy danych',
            subtitle:
                'Pobierz wszystkie dane do pliku albo wczytaj je z wcześniej zapisanej kopii.',
          ),
          const SizedBox(height: 16),
          FormSectionCard(
            title: 'Eksport',
            subtitle:
                'Zapisuje konta, lokalizacje, katalog materiałów, partie i całą historię ruchów do pliku JSON.',
            child: SizedBox(
              width: double.infinity,
              child: FilledButton.icon(
                onPressed: isBusy ? null : _export,
                icon: _isExporting
                    ? const SizedBox(
                        width: 16,
                        height: 16,
                        child: CircularProgressIndicator(strokeWidth: 2),
                      )
                    : const Icon(Icons.download_rounded),
                label: Text(_isExporting ? 'Eksportowanie...' : 'Eksportuj bazę danych'),
              ),
            ),
          ),
          const SizedBox(height: 12),
          FormSectionCard(
            title: 'Import',
            subtitle:
                'Usuwa obecne dane i wczytuje dane z pliku kopii. Tej operacji nie można cofnąć.',
            child: SizedBox(
              width: double.infinity,
              child: OutlinedButton.icon(
                onPressed: isBusy ? null : _import,
                icon: _isImporting
                    ? const SizedBox(
                        width: 16,
                        height: 16,
                        child: CircularProgressIndicator(strokeWidth: 2),
                      )
                    : const Icon(Icons.upload_rounded),
                label: Text(_isImporting ? 'Importowanie...' : 'Importuj bazę z pliku'),
              ),
            ),
          ),
        ],
      ),
    );
  }
}
