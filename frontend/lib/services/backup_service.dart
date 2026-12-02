import 'dart:convert';

import 'package:dartz/dartz.dart';
import 'package:dio/dio.dart';

/// Eksport i import calej bazy danych (tylko dla administratora).
class BackupService {
  final Dio _dio;

  BackupService(this._dio);

  Future<Either<String, List<int>>> exportDatabase() async {
    try {
      final response = await _dio.get<List<int>>(
        '/backup/export',
        // Dluzszy limit czasu niz domyslne 10 s - przy duzej bazie i budzacym sie
        // serwerze na Renderze odpowiedz moze przyjsc pozniej.
        options: Options(
          responseType: ResponseType.bytes,
          receiveTimeout: const Duration(minutes: 3),
        ),
      );

      return Right(response.data ?? []);
    } on DioException catch (e) {
      return Left(_mapDioError(e));
    } catch (_) {
      return const Left('Wystąpił nieoczekiwany błąd podczas eksportu bazy.');
    }
  }

  Future<Either<String, String>> importDatabase(List<int> fileBytes) async {
    Map<String, dynamic> backup;

    try {
      backup = jsonDecode(utf8.decode(fileBytes)) as Map<String, dynamic>;
    } catch (_) {
      return const Left('Wybrany plik nie jest poprawnym plikiem kopii (JSON).');
    }

    if (backup['format'] != 'wms-backup') {
      return const Left('Wybrany plik nie jest kopią bazy z tej aplikacji.');
    }

    try {
      final response = await _dio.post(
        '/backup/import',
        data: backup,
        options: Options(
          sendTimeout: const Duration(minutes: 3),
          receiveTimeout: const Duration(minutes: 3),
        ),
      );

      final data = response.data;
      if (data is Map<String, dynamic> && data['message'] is String) {
        return Right(data['message'] as String);
      }

      return const Right('Baza danych została zaimportowana.');
    } on DioException catch (e) {
      return Left(_mapDioError(e));
    } catch (_) {
      return const Left('Wystąpił nieoczekiwany błąd podczas importu bazy.');
    }
  }

  String _mapDioError(DioException e) {
    final data = e.response?.data;
    if (data is Map<String, dynamic> && data['message'] is String) {
      return data['message'] as String;
    }

    if (e.type == DioExceptionType.connectionTimeout ||
        e.type == DioExceptionType.receiveTimeout ||
        e.type == DioExceptionType.sendTimeout ||
        e.type == DioExceptionType.connectionError) {
      return 'Brak połączenia z serwerem.';
    }

    return 'Błąd API: ${e.response?.statusCode ?? 'brak kodu'}';
  }
}
