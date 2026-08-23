import 'auth_service.dart';

class ReportService {
  const ReportService(this.authService);

  final AuthService authService;

  Future<Map<String, dynamic>> dashboard({String period = 'today'}) async {
    final response = await authService.authorizedGet(
      '/dashboard?period=$period',
    );
    return Map<String, dynamic>.from(response['data'] as Map);
  }

  Future<Map<String, dynamic>> report(
    String type, {
    String period = 'today',
    DateTime? dateFrom,
    DateTime? dateTo,
  }) async {
    String date(DateTime value) => value.toIso8601String().split('T').first;
    final query = dateFrom == null
        ? 'period=$period'
        : 'date_from=${date(dateFrom)}&date_to=${date(dateTo ?? dateFrom)}';
    final response = await authService.authorizedGet('/reports/$type?$query');
    return Map<String, dynamic>.from(response['data'] as Map);
  }
}
