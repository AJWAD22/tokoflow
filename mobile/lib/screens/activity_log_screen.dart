import 'package:flutter/material.dart';

import '../core/formatters.dart';
import '../services/auth_service.dart';

class ActivityLogScreen extends StatefulWidget {
  const ActivityLogScreen({super.key, required this.authService});
  final AuthService authService;
  @override
  State<ActivityLogScreen> createState() => _ActivityLogScreenState();
}

class _ActivityLogScreenState extends State<ActivityLogScreen> {
  List<dynamic> _logs = const [];
  bool _loading = true;
  String? _error;
  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final response = await widget.authService.authorizedGet('/activity-logs');
      final data = Map<String, dynamic>.from(response['data'] as Map);
      if (mounted) setState(() => _logs = data['data'] as List<dynamic>? ?? []);
    } catch (error) {
      if (mounted) setState(() => _error = error.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Aktivitas')),
    body: _loading
        ? const Center(child: CircularProgressIndicator())
        : _error != null
        ? Center(child: Text(_error!, textAlign: TextAlign.center))
        : _logs.isEmpty
        ? const Center(
            child: Text('Belum ada aktivitas penting yang tercatat.'),
          )
        : RefreshIndicator(
            onRefresh: _load,
            child: ListView.separated(
              itemCount: _logs.length,
              separatorBuilder: (_, _) => const Divider(height: 1),
              itemBuilder: (_, index) {
                final log = Map<String, dynamic>.from(_logs[index] as Map);
                final user = log['user'] is Map
                    ? Map<String, dynamic>.from(log['user'] as Map)
                    : null;
                return ListTile(
                  leading: const Icon(Icons.history),
                  title: Text(log['description'].toString()),
                  subtitle: Text(
                    '${user?['name'] ?? 'Sistem'} • ${log['action']}',
                  ),
                  trailing: Text(
                    formatDateTime(
                      DateTime.parse(log['created_at'].toString()).toLocal(),
                    ),
                  ),
                );
              },
            ),
          ),
  );
}
