import 'package:file_picker/file_picker.dart';

import '../models/forum_models.dart';
import 'repository.dart';

/// Client forum diskusi. Endpoint-nya sama untuk warga belajar dan tutor/admin
/// (server yang membatasi mapel mana yang boleh dibuka), jadi dipakai di kedua mode.
class ForumApi {
  static ApiRepository get _api => AppConfig.api;

  static Future<List<ForumCourse>> courses() async => [
        for (final e in await _api.get('/forum/courses') as List) ForumCourse.fromJson(e as Map<String, dynamic>),
      ];

  static Future<List<ForumTopic>> topics(int courseId) async => [
        for (final e in await _api.get('/courses/$courseId/topics') as List)
          ForumTopic.fromJson(e as Map<String, dynamic>),
      ];

  static Future<ForumTopic> topic(int id) async => ForumTopic.fromJson(await _api.get('/topics/$id'));

  static Future<ForumTopic> createTopic(int courseId, String title, String body, {PlatformFile? photo}) async =>
      ForumTopic.fromJson(await _api.upload('/courses/$courseId/topics', {'title': title, 'body': body},
          files: {if (photo != null) 'photo': photo}, fallback: 'Gagal membuat topik'));

  static Future<ForumReply> reply(int topicId, String body, {PlatformFile? photo}) async =>
      ForumReply.fromJson(await _api.upload('/topics/$topicId/replies', {'body': body},
          files: {if (photo != null) 'photo': photo}, fallback: 'Gagal mengirim balasan'));

  static Future<void> deleteTopic(int id) => _api.delete('/topics/$id');

  static Future<void> deleteReply(int id) => _api.delete('/replies/$id');

  static Future<void> moderate(int topicId, {bool? pinned, bool? locked}) => _api.post('/topics/$topicId/moderate', {
        if (pinned != null) 'pinned': pinned ? '1' : '0',
        if (locked != null) 'locked': locked ? '1' : '0',
      });

  static Future<void> toggleAnswer(int replyId) => _api.post('/replies/$replyId/answer');
}
