import 'package:flutter/material.dart';

import '../../core/build_info.dart';
import '../../core/updater.dart';
import '../../core/format.dart';
import '../../core/theme.dart';
import '../../data/repository.dart';
import '../../models/tutor_models.dart';
import '../../widgets/common.dart';
import '../profil_screen.dart';
import 'absen_screen.dart';
import 'pengumuman_tutor_screen.dart';
import 'tutor_kelas_screen.dart';

/// Tampilan utama untuk akun tutor/admin.
class TutorShell extends StatefulWidget {
  const TutorShell({super.key});

  @override
  State<TutorShell> createState() => _TutorShellState();
}

class _TutorShellState extends State<TutorShell> {
  int _index = 0;

  void goTo(int i) => setState(() => _index = i);

  @override
  Widget build(BuildContext context) {
    final pages = [
      TutorHomeScreen(onOpenTab: goTo),
      const TutorKelasScreen(),
      const TutorJadwalScreen(),
      const PengumumanTutorScreen(),
      const TutorProfilScreen(),
    ];
    return PopScope(
      canPop: _index == 0,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) goTo(0);
      },
      child: Scaffold(
        body: IndexedStack(index: _index, children: pages),
        bottomNavigationBar: NavigationBar(
          selectedIndex: _index,
          onDestinationSelected: goTo,
          backgroundColor: Colors.white,
          indicatorColor: AppColors.primaryLight,
          height: 66,
          labelBehavior: NavigationDestinationLabelBehavior.alwaysShow,
          destinations: [
            NavigationDestination(
                icon: const Icon(Icons.home_outlined),
                selectedIcon: Icon(Icons.home_rounded, color: AppColors.primary),
                label: 'Beranda'),
            NavigationDestination(
                icon: const Icon(Icons.class_outlined),
                selectedIcon: Icon(Icons.class_rounded, color: AppColors.primary),
                label: 'Kelas'),
            NavigationDestination(
                icon: const Icon(Icons.fact_check_outlined),
                selectedIcon: Icon(Icons.fact_check_rounded, color: AppColors.primary),
                label: 'Absensi'),
            NavigationDestination(
                icon: const Icon(Icons.campaign_outlined),
                selectedIcon: Icon(Icons.campaign_rounded, color: AppColors.primary),
                label: 'Info'),
            NavigationDestination(
                icon: const Icon(Icons.person_outline_rounded),
                selectedIcon: Icon(Icons.person_rounded, color: AppColors.primary),
                label: 'Profil'),
          ],
        ),
      ),
    );
  }
}

class TutorHomeScreen extends StatefulWidget {
  final ValueChanged<int> onOpenTab;

  const TutorHomeScreen({super.key, required this.onOpenTab});

  @override
  State<TutorHomeScreen> createState() => _TutorHomeScreenState();
}

class _TutorHomeScreenState extends State<TutorHomeScreen> {
  late Future<List<dynamic>> _future = _load();

  Future<List<dynamic>> _load() {
    final api = AppConfig.tutor;
    return Future.wait([api.me(), api.courses(), api.schedules()]);
  }

  Future<void> _reload() async {
    final f = _load();
    setState(() {
      _future = f;
    });
    await f;
  }

  Future<void> _push(Widget page) async {
    await Navigator.of(context).push(MaterialPageRoute(builder: (_) => page));
    if (mounted) _reload();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: Loader<List<dynamic>>(
        future: _future,
        builder: (data) {
          final me = data[0] as TutorProfile;
          final courses = data[1] as List<TutorCourse>;
          final today = (data[2] as List<TutorSchedule>).where((s) => s.isToday).toList();
          final students = {for (final c in courses) c.group: c.totalSiswa}.values.fold(0, (a, b) => a + b);
          final ungraded = courses.where((c) => c.belumDinilai > 0).toList();
          final ungradedTotal = ungraded.fold(0, (a, c) => a + c.belumDinilai);

          return RefreshIndicator(
            onRefresh: _reload,
            child: ListView(
              padding: EdgeInsets.zero,
              children: [
                _TutorHeader(profile: me, courses: courses.length),
                Padding(
                  padding: const EdgeInsets.fromLTRB(16, 16, 16, 24),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Row(
                        children: [
                          _Stat('Mapel', '${courses.length}', Icons.class_rounded, AppColors.primary),
                          const SizedBox(width: 10),
                          _Stat('Warga belajar', '$students', Icons.groups_rounded, AppColors.success),
                          const SizedBox(width: 10),
                          _Stat('Perlu dinilai', '$ungradedTotal', Icons.rate_review_rounded,
                              ungradedTotal > 0 ? AppColors.accent : AppColors.textMuted),
                        ],
                      ),
                      const SizedBox(height: 20),
                      SectionHeader(title: 'Jadwal Hari Ini', onSeeAll: () => widget.onOpenTab(2)),
                      if (today.isEmpty)
                        const AppCard(
                          child: Text('Tidak ada jadwal mengajar hari ini',
                              style: TextStyle(color: AppColors.textMuted)),
                        ),
                      for (final s in today) ...[
                        TutorScheduleCard(schedule: s, onTap: () => _push(AbsenScreen(scheduleId: s.id))),
                        const SizedBox(height: 10),
                      ],
                      const SizedBox(height: 10),
                      const SectionHeader(title: 'Tugas Perlu Dinilai'),
                      if (ungraded.isEmpty)
                        const AppCard(
                          child: Text('Semua kiriman tugas sudah dinilai 👍',
                              style: TextStyle(color: AppColors.textMuted)),
                        ),
                      for (final c in ungraded) ...[
                        AppCard(
                          onTap: () => _push(TutorCourseScreen(course: c, initialTab: 1)),
                          child: Row(
                            children: [
                              IconBadge(icon: c.icon, color: c.color),
                              const SizedBox(width: 12),
                              Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text(c.name, style: const TextStyle(fontWeight: FontWeight.w700)),
                                    Text(c.group,
                                        style: const TextStyle(color: AppColors.textMuted, fontSize: 12.5)),
                                  ],
                                ),
                              ),
                              StatusChip(label: '${c.belumDinilai} kiriman', color: AppColors.accent),
                            ],
                          ),
                        ),
                        const SizedBox(height: 10),
                      ],
                      if (courses.isEmpty) ...[
                        const SizedBox(height: 10),
                        AppCard(
                          color: AppColors.primaryLight,
                          child: const Text(
                            'Akunmu belum terhubung ke mapel mana pun. Minta admin PKBM memilih '
                            'akunmu di kolom "Akun tutor" pada data mata pelajaran.',
                            style: TextStyle(height: 1.4),
                          ),
                        ),
                      ],
                    ],
                  ),
                ),
              ],
            ),
          );
        },
      ),
    );
  }
}

class _TutorHeader extends StatelessWidget {
  final TutorProfile profile;
  final int courses;

  const _TutorHeader({required this.profile, required this.courses});

  @override
  Widget build(BuildContext context) {
    final hour = DateTime.now().hour;
    final greet = hour < 11
        ? 'Selamat pagi'
        : (hour < 15 ? 'Selamat siang' : (hour < 18 ? 'Selamat sore' : 'Selamat malam'));
    return Container(
      padding: EdgeInsets.fromLTRB(20, MediaQuery.of(context).padding.top + 20, 20, 24),
      decoration: BoxDecoration(
        gradient: LinearGradient(
          colors: [AppColors.primary, AppColors.primaryDark],
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
        ),
      ),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text('$greet,', style: const TextStyle(color: Colors.white70, fontSize: 14)),
                const SizedBox(height: 2),
                Text(profile.name,
                    style: const TextStyle(color: Colors.white, fontSize: 20, fontWeight: FontWeight.w800)),
                const SizedBox(height: 6),
                Text(
                  '${profile.isAdmin ? 'Admin' : 'Tutor'} · ${shortDate(DateTime.now())}',
                  style: const TextStyle(color: Colors.white70, fontSize: 13),
                ),
              ],
            ),
          ),
          const CircleAvatar(
            radius: 26,
            backgroundColor: Colors.white24,
            child: Icon(Icons.co_present_rounded, color: Colors.white, size: 28),
          ),
        ],
      ),
    );
  }
}

class _Stat extends StatelessWidget {
  final String label;
  final String value;
  final IconData icon;
  final Color color;

  const _Stat(this.label, this.value, this.icon, this.color);

  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: AppCard(
        padding: const EdgeInsets.all(12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Icon(icon, color: color, size: 22),
            const SizedBox(height: 8),
            Text(value, style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w800)),
            Text(label,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(color: AppColors.textMuted, fontSize: 12)),
          ],
        ),
      ),
    );
  }
}

class TutorProfilScreen extends StatelessWidget {
  const TutorProfilScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Profil'), automaticallyImplyLeading: false),
      body: Loader<TutorProfile>(
        future: AppConfig.tutor.me(),
        builder: (p) => ListView(
          padding: const EdgeInsets.all(16),
          children: [
            AppCard(
              child: Row(
                children: [
                  CircleAvatar(
                    radius: 32,
                    backgroundColor: AppColors.primaryLight,
                    child: Icon(Icons.co_present_rounded, size: 36, color: AppColors.primary),
                  ),
                  const SizedBox(width: 14),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(p.name, style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w800)),
                        const SizedBox(height: 4),
                        StatusChip(
                            label: p.isAdmin ? 'Admin' : 'Tutor',
                            color: p.isAdmin ? AppColors.purple : AppColors.primary),
                        const SizedBox(height: 4),
                        Text('Username: ${p.username}',
                            style: const TextStyle(color: AppColors.textMuted, fontSize: 13)),
                        if (p.email.isNotEmpty)
                          Text(p.email, style: const TextStyle(color: AppColors.textMuted, fontSize: 13)),
                      ],
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 16),
            AppCard(
              padding: const EdgeInsets.symmetric(vertical: 4),
              child: Column(
                children: [
                  ListTile(
                    leading: const Icon(Icons.lock_outline_rounded, color: AppColors.text),
                    title: const Text('Ubah Password',
                        style: TextStyle(fontWeight: FontWeight.w600, fontSize: 14)),
                    trailing: const Icon(Icons.chevron_right_rounded, color: AppColors.textMuted),
                    onTap: () => Navigator.of(context)
                        .push(MaterialPageRoute(builder: (_) => const UbahPasswordScreen())),
                  ),
                  ListTile(
                    leading: const Icon(Icons.help_outline_rounded, color: AppColors.text),
                    title: const Text('Bantuan', style: TextStyle(fontWeight: FontWeight.w600, fontSize: 14)),
                    trailing: const Icon(Icons.chevron_right_rounded, color: AppColors.textMuted),
                    onTap: () => contactAdmin(context),
                  ),
                  ListTile(
                    leading: const Icon(Icons.system_update_rounded, color: AppColors.text),
                    title: const Text('Cek Pembaruan',
                        style: TextStyle(fontWeight: FontWeight.w600, fontSize: 14)),
                    subtitle: const Text('Versi $appVersion', style: TextStyle(fontSize: 12)),
                    trailing: const Icon(Icons.chevron_right_rounded, color: AppColors.textMuted),
                    onTap: () => AppUpdater.checkManually(context),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 24),
            OutlinedButton.icon(
              style: OutlinedButton.styleFrom(
                foregroundColor: AppColors.danger,
                side: const BorderSide(color: AppColors.danger, width: 1.4),
              ),
              onPressed: () => confirmLogout(context),
              icon: const Icon(Icons.logout_rounded),
              label: const Text('Keluar'),
            ),
          ],
        ),
      ),
    );
  }
}
