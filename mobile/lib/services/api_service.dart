import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'api_config.dart';

class ApiException implements Exception {
  const ApiException(this.message, {this.statusCode});

  final String message;
  final int? statusCode;

  @override
  String toString() => message;
}

class ApiService {
  ApiService({HttpClient? client}) : _client = client ?? HttpClient();

  final HttpClient _client;

  Future<Map<String, dynamic>> get(
    String path, {
    String? token,
    Map<String, String>? headers,
  }) {
    return _request('GET', path, token: token, headers: headers);
  }

  Future<Map<String, dynamic>> post(
    String path, {
    Map<String, dynamic>? body,
    String? token,
    Map<String, String>? headers,
  }) {
    return _request('POST', path, body: body, token: token, headers: headers);
  }

  Future<Map<String, dynamic>> put(
    String path, {
    Map<String, dynamic>? body,
    String? token,
    Map<String, String>? headers,
  }) {
    return _request('PUT', path, body: body, token: token, headers: headers);
  }

  Future<Map<String, dynamic>> delete(
    String path, {
    String? token,
    Map<String, String>? headers,
  }) {
    return _request('DELETE', path, token: token, headers: headers);
  }

  Future<Map<String, dynamic>> _request(
    String method,
    String path, {
    Map<String, dynamic>? body,
    String? token,
    Map<String, String>? headers,
  }) async {
    try {
      final normalizedPath = path.startsWith('/') ? path : '/$path';
      final uri = Uri.parse('${ApiConfig.baseUrl}$normalizedPath');
      final request = await _client
          .openUrl(method, uri)
          .timeout(const Duration(seconds: 10));

      request.headers.set(HttpHeaders.acceptHeader, 'application/json');
      headers?.forEach(request.headers.set);
      if (token != null) {
        request.headers.set(HttpHeaders.authorizationHeader, 'Bearer $token');
      }
      if (body != null) {
        request.headers.contentType = ContentType.json;
        request.add(utf8.encode(jsonEncode(body)));
      }

      final response = await request.close().timeout(
        const Duration(seconds: 10),
      );
      final responseBody = await utf8.decoder.bind(response).join();
      final decoded = responseBody.isEmpty
          ? <String, dynamic>{}
          : jsonDecode(responseBody);
      final payload = Map<String, dynamic>.from(decoded as Map);

      if (response.statusCode < 200 || response.statusCode >= 300) {
        final fallback = switch (response.statusCode) {
          401 => 'Sesi Anda berakhir. Silakan login kembali.',
          403 => 'Anda tidak memiliki izin untuk tindakan ini.',
          422 => 'Data belum valid. Periksa kembali isian Anda.',
          _ when response.statusCode >= 500 =>
            'Server sedang bermasalah. Coba beberapa saat lagi.',
          _ => 'Permintaan ke server gagal.',
        };
        throw ApiException(
          payload['message'] as String? ?? fallback,
          statusCode: response.statusCode,
        );
      }

      return payload;
    } on ApiException {
      rethrow;
    } on SocketException {
      throw const ApiException(
        'Tidak dapat terhubung ke server. Periksa koneksi dan alamat API.',
      );
    } on HttpException {
      throw const ApiException('Respons server tidak dapat diproses.');
    } on FormatException {
      throw const ApiException('Format respons server tidak valid.');
    } on TimeoutException {
      throw const ApiException(
        'Koneksi ke server terlalu lama. Silakan coba lagi.',
      );
    } catch (_) {
      throw const ApiException(
        'Terjadi kendala saat memproses data. Silakan coba lagi.',
      );
    }
  }

  Future<Map<String, dynamic>> getHealth() => get('/health');

  void close() => _client.close();
}
