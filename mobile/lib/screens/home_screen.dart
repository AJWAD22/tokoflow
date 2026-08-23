import 'package:flutter/material.dart';

import '../core/app_assets.dart';
import '../core/app_router.dart';
import '../core/formatters.dart';
import '../services/auth_service.dart';
import '../services/report_service.dart';
import '../widgets/app_states.dart';

class HomeScreen extends StatefulWidget {
  const HomeScreen({super.key, required this.authService});
  final AuthService authService;
  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> {
  late final ReportService _reports = ReportService(widget.authService);
  Map<String, dynamic>? _dashboard;
  bool _loading = true;
  bool _loggingOut = false;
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
      final data = await _reports.dashboard();
      if (mounted) setState(() => _dashboard = data);
    } catch (error) {
      if (mounted) setState(() => _error = error.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _openOperational(String route) async {
    final branch = await widget.authService.ensureOperationalBranch();
    if (!mounted) return;
    if (branch == null) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Pilih cabang aktif sebelum membuka menu ini.'),
        ),
      );
      return;
    }
    await Navigator.of(context).pushNamed(route);
    if (mounted) _load();
  }

  Future<void> _logout() async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Keluar dari TokoFlow?'),
        content: const Text('Anda perlu login kembali untuk melanjutkan.'),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Batal'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Logout'),
          ),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;
    setState(() => _loggingOut = true);
    await widget.authService.logout();
    if (mounted) {
      Navigator.of(context)
          .pushNamedAndRemoveUntil(AppRouter.login, (_) => false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final auth = widget.authService;
    final primary = <_MenuData>[
      if (auth.hasPermission('sales.create'))
        _MenuData(
          Icons.point_of_sale_rounded,
          'Kasir',
          () => _openOperational(AppRouter.cashier),
        ),
      if (auth.hasPermission('products.view'))
        _MenuData(
          Icons.inventory_2_outlined,
          'Produk',
          () => Navigator.pushNamed(context, AppRouter.products),
        ),
      if (auth.hasPermission('inventory.view'))
        _MenuData(
          Icons.warehouse_outlined,
          'Stok',
          () => _openOperational(AppRouter.inventory),
        ),
      if (auth.hasPermission('sales.view'))
        _MenuData(
          Icons.receipt_long_outlined,
          'Transaksi',
          () => _openOperational(AppRouter.sales),
        ),
    ];
    final more = <_MenuData>[
      if (auth.hasPermission('expenses.view'))
        _MenuData(
          Icons.account_balance_wallet_outlined,
          'Pengeluaran',
          () => _openOperational(AppRouter.expenses),
        ),
      if (auth.hasPermission('reports.view'))
        _MenuData(
          Icons.assessment_outlined,
          'Laporan',
          () => Navigator.pushNamed(context, AppRouter.reports),
        ),
      if (auth.hasPermission('activity.view'))
        _MenuData(
          Icons.history_rounded,
          'Aktivitas',
          () => Navigator.pushNamed(context, AppRouter.activity),
        ),
      if (auth.isOwner)
        _MenuData(
          Icons.store_mall_directory_outlined,
          'Cabang',
          () => Navigator.pushNamed(context, AppRouter.branches),
        ),
      if (auth.isOwner)
        _MenuData(
          Icons.people_outline,
          'Pegawai',
          () => Navigator.pushNamed(context, AppRouter.employees),
        ),
      if (auth.isOwner)
        _MenuData(
          Icons.admin_panel_settings_outlined,
          'Role & Izin',
          () => Navigator.pushNamed(context, AppRouter.roles),
        ),
      if (auth.isOwner)
        _MenuData(
          Icons.local_offer_outlined,
          'Promo',
          () => Navigator.pushNamed(context, AppRouter.promotions),
        ),
      if (auth.hasPermission('categories.view'))
        _MenuData(
          Icons.category_outlined,
          'Kategori',
          () => Navigator.pushNamed(context, AppRouter.categories),
        ),
      if (auth.hasPermission('units.view'))
        _MenuData(
          Icons.straighten_outlined,
          'Satuan',
          () => Navigator.pushNamed(context, AppRouter.units),
        ),
    ];

    return Scaffold(
      appBar: AppBar(
        title: Row(
          children: [
            ClipRRect(
              borderRadius: BorderRadius.circular(8),
              child: Image.asset(AppAssets.logo, width: 34, height: 34),
            ),
            const SizedBox(width: 10),
            const Text('TokoFlow'),
          ],
        ),
        actions: [
          IconButton(
            onPressed: _loading ? null : _load,
            icon: const Icon(Icons.refresh),
            tooltip: 'Muat ulang',
          ),
          PopupMenuButton<String>(
            tooltip: 'Menu akun',
            onSelected: (value) {
              if (value == 'logout') _logout();
            },
            itemBuilder: (_) => const [
              PopupMenuItem(
                value: 'logout',
                child: Row(
                  children: [
                    Icon(Icons.logout),
                    SizedBox(width: 10),
                    Text('Logout'),
                  ],
                ),
              ),
            ],
          ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 32),
          children: [
            _WelcomeCard(auth: auth),
            if (auth.isOwner && auth.branches.isNotEmpty) ...[
              const SizedBox(height: 14),
              DropdownButtonFormField<int?>(
                initialValue: auth.selectedBranchId,
                decoration: const InputDecoration(
                  prefixIcon: Icon(Icons.storefront_outlined),
                  labelText: 'Cabang aktif',
                ),
                items: [
                  const DropdownMenuItem<int?>(
                    value: null,
                    child: Text('Semua Cabang (ringkasan)'),
                  ),
                  ...auth.branches.map(
                    (branch) => DropdownMenuItem<int?>(
                      value: branch.id,
                      child: Text(branch.name),
                    ),
                  ),
                ],
                onChanged: _loading
                    ? null
                    : (value) async {
                        await auth.selectBranch(value);
                        await _load();
                      },
              ),
            ],
            const SizedBox(height: 24),
            const _SectionTitle(
              title: 'Ringkasan hari ini',
              subtitle: 'Tarik ke bawah untuk memperbarui data',
            ),
            const SizedBox(height: 12),
            if (_loading)
              const SizedBox(
                height: 180,
                child: AppLoadingState(label: 'Menyiapkan ringkasan...'),
              )
            else if (_error != null)
              AppErrorState(message: _error!, onRetry: _load)
            else
              _DashboardCards(
                data: _dashboard ?? const {},
                showProfit: auth.hasPermission('reports.profit'),
              ),
            if (primary.isNotEmpty) ...[
              const SizedBox(height: 26),
              const _SectionTitle(
                title: 'Akses cepat',
                subtitle: 'Operasional yang paling sering digunakan',
              ),
              const SizedBox(height: 12),
              _MenuGrid(items: primary, emphasized: true),
            ],
            if (more.isNotEmpty) ...[
              const SizedBox(height: 26),
              const _SectionTitle(
                title: 'Kelola toko',
                subtitle: 'Pengaturan dan informasi lainnya',
              ),
              const SizedBox(height: 12),
              _MenuGrid(items: more),
            ],
            const SizedBox(height: 24),
            OutlinedButton.icon(
              onPressed: _loggingOut ? null : _logout,
              icon: _loggingOut
                  ? const SizedBox.square(
                      dimension: 18,
                      child: CircularProgressIndicator(strokeWidth: 2),
                    )
                  : const Icon(Icons.logout),
              label: const Text('Logout'),
            ),
          ],
        ),
      ),
    );
  }
}

class _WelcomeCard extends StatelessWidget {
  const _WelcomeCard({required this.auth});
  final AuthService auth;
  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.all(20),
    decoration: BoxDecoration(
      gradient: const LinearGradient(
        colors: [Color(0xFF1D4ED8), Color(0xFF2563EB), Color(0xFF0F766E)],
      ),
      borderRadius: BorderRadius.circular(22),
      boxShadow: const [
        BoxShadow(
          color: Color(0x332563EB),
          blurRadius: 18,
          offset: Offset(0, 8),
        ),
      ],
    ),
    child: Row(
      children: [
        const CircleAvatar(
          radius: 25,
          backgroundColor: Colors.white24,
          child: Icon(Icons.storefront, color: Colors.white, size: 28),
        ),
        const SizedBox(width: 14),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                auth.business?.name ?? 'TokoFlow',
                style: Theme.of(context).textTheme.titleLarge?.copyWith(
                  color: Colors.white,
                  fontWeight: FontWeight.w800,
                ),
              ),
              const SizedBox(height: 4),
              Text(
                '${auth.owner?.name ?? '-'} · ${auth.isOwner ? 'Owner' : auth.role?.name ?? 'Pegawai'}',
                style: const TextStyle(color: Color(0xFFEFF6FF)),
              ),
              if (!auth.isOwner && auth.selectedBranch != null)
                Text(
                  auth.selectedBranch!.name,
                  style: const TextStyle(color: Color(0xFFDBEAFE)),
                ),
            ],
          ),
        ),
      ],
    ),
  );
}

class _SectionTitle extends StatelessWidget {
  const _SectionTitle({required this.title, required this.subtitle});
  final String title;
  final String subtitle;
  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      Text(
        title,
        style: Theme.of(context).textTheme.titleLarge
            ?.copyWith(fontWeight: FontWeight.w800),
      ),
      const SizedBox(height: 2),
      Text(subtitle, style: Theme.of(context).textTheme.bodySmall),
    ],
  );
}

class _DashboardCards extends StatelessWidget {
  const _DashboardCards({required this.data, required this.showProfit});
  final Map<String, dynamic> data;
  final bool showProfit;
  @override
  Widget build(BuildContext context) {
    final items = [
      _MetricData(
        'Penjualan',
        formatRupiah('${data['sales_total'] ?? 0}'),
        Icons.trending_up,
        const Color(0xFF1D4ED8),
      ),
      if (showProfit && data['gross_profit'] != null)
        _MetricData(
          'Perkiraan laba',
          formatRupiah('${data['gross_profit']}'),
          Icons.savings_outlined,
          const Color(0xFF047857),
        ),
      _MetricData(
        'Transaksi',
        '${data['sales_count'] ?? 0}',
        Icons.receipt_long_outlined,
        const Color(0xFF7C3AED),
      ),
      _MetricData(
        'Pengeluaran',
        formatRupiah('${data['expenses_total'] ?? 0}'),
        Icons.payments_outlined,
        const Color(0xFFD97706),
      ),
      _MetricData(
        'Refund',
        formatRupiah('${data['returns_total'] ?? 0}'),
        Icons.keyboard_return,
        const Color(0xFFDC2626),
      ),
      _MetricData(
        'Stok menipis',
        '${data['low_stock_count'] ?? 0} produk',
        Icons.warning_amber_rounded,
        const Color(0xFFB45309),
      ),
    ];
    return LayoutBuilder(
      builder: (context, constraints) {
        final columns = constraints.maxWidth >= 760 ? 3 : 2;
        final width = (constraints.maxWidth - (columns - 1) * 10) / columns;
        return Wrap(
          spacing: 10,
          runSpacing: 10,
          children: items
              .map(
                (item) => SizedBox(
                  width: width,
                  child: _Metric(item: item),
                ),
              )
              .toList(),
        );
      },
    );
  }
}

class _MetricData {
  const _MetricData(this.label, this.value, this.icon, this.color);
  final String label;
  final String value;
  final IconData icon;
  final Color color;
}

class _Metric extends StatelessWidget {
  const _Metric({required this.item});
  final _MetricData item;
  @override
  Widget build(BuildContext context) => Card(
    child: Padding(
      padding: const EdgeInsets.all(14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(item.icon, color: item.color),
          const SizedBox(height: 12),
          Text(item.label, style: Theme.of(context).textTheme.bodySmall),
          const SizedBox(height: 3),
          FittedBox(
            fit: BoxFit.scaleDown,
            alignment: Alignment.centerLeft,
            child: Text(
              item.value,
              style: Theme.of(context).textTheme.titleMedium
                  ?.copyWith(fontWeight: FontWeight.w800),
            ),
          ),
        ],
      ),
    ),
  );
}

class _MenuData {
  const _MenuData(this.icon, this.label, this.onTap);
  final IconData icon;
  final String label;
  final VoidCallback onTap;
}

class _MenuGrid extends StatelessWidget {
  const _MenuGrid({required this.items, this.emphasized = false});
  final List<_MenuData> items;
  final bool emphasized;
  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, constraints) {
      final columns = constraints.maxWidth >= 720 ? 4 : 2;
      final width = (constraints.maxWidth - (columns - 1) * 10) / columns;
      return Wrap(
        spacing: 10,
        runSpacing: 10,
        children: items
            .map(
              (item) => SizedBox(
                width: width,
                height: emphasized ? 94 : 78,
                child: Card(
                  child: InkWell(
                    onTap: item.onTap,
                    borderRadius: BorderRadius.circular(18),
                    child: Padding(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 12,
                        vertical: 10,
                      ),
                      child: Row(
                        children: [
                          CircleAvatar(
                            backgroundColor: Theme.of(context)
                                .colorScheme
                                .primaryContainer,
                            child: Icon(
                              item.icon,
                              color: Theme.of(context).colorScheme.primary,
                            ),
                          ),
                          const SizedBox(width: 10),
                          Expanded(
                            child: Text(
                              item.label,
                              style: const TextStyle(
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
              ),
            )
            .toList(),
      );
    },
  );
}
