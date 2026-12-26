# 게시판 — 확장점

> 발행/구독 훅·미들웨어·채널·스케줄 · 진입점: [AGENTS.md](../AGENTS.md)

## 발행 훅

<!-- @generated:hooks-published START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
발행 훅 199종 / 호출 지점 213곳. 이 중 199종은 `getHooks()` 선언에 없어 소스에서 자동 감지한 것입니다 — 선언에 추가하면 유형과 설명이 함께 실립니다.

| 훅 이름 | 유형 | 설명 | 발행 위치 |
|---|---|---|---|
| `core.module_settings.after_save` | action | — | `src/Http/Controllers/Admin/BoardSettingsController.php:192` |
| `core.module_settings.before_save` | action | — | `src/Http/Controllers/Admin/BoardSettingsController.php:143` |
| `core.module_settings.filter_save_data` | filter | — | `src/Http/Controllers/Admin/BoardSettingsController.php:144` |
| `seed.sirsoft-board.board_permissions.translations` | filter | — | `src/Services/BoardPermissionService.php:221` 외 1곳 |
| `seed.sirsoft-board.sample_boards.translations` | filter | — | `src/Services/ProductInquiryBoardProvisioner.php:67` |
| `sirsoft-board.attachment.after_delete` | action | — | `src/Services/AttachmentService.php:887` |
| `sirsoft-board.attachment.after_download` | action | — | `src/Services/AttachmentService.php:1328` |
| `sirsoft-board.attachment.after_link` | action | — | `src/Services/AttachmentService.php:271` 외 2곳 |
| `sirsoft-board.attachment.after_reorder` | action | — | `src/Services/AttachmentService.php:1088` |
| `sirsoft-board.attachment.after_upload` | action | — | `src/Services/AttachmentService.php:246` |
| `sirsoft-board.attachment.before_delete` | action | — | `src/Services/AttachmentService.php:866` |
| `sirsoft-board.attachment.before_reorder` | action | — | `src/Services/AttachmentService.php:1083` |
| `sirsoft-board.attachment.before_upload` | action | — | `src/Services/AttachmentService.php:156` |
| `sirsoft-board.attachment.filter_upload_file` | filter | — | `src/Services/AttachmentService.php:159` |
| `sirsoft-board.attachment.reorder_validation_rules` | filter | — | `src/Http/Requests/ReorderAttachmentsRequest.php:40` |
| `sirsoft-board.attachment.upload_validation_rules` | filter | — | `src/Http/Requests/UploadAttachmentRequest.php:102` |
| `sirsoft-board.author_ip.after_prune` | action | — | `src/Privacy/BoardIpRetentionHandler.php:135` |
| `sirsoft-board.author_ip.before_prune` | action | — | `src/Privacy/BoardIpRetentionHandler.php:130` |
| `sirsoft-board.board.after_add_to_menu` | action | — | `src/Services/BoardService.php:2292` |
| `sirsoft-board.board.after_bulk_members` | action | — | `src/Services/BoardService.php:2854` |
| `sirsoft-board.board.after_create` | action | — | `src/Services/BoardService.php:1082` |
| `sirsoft-board.board.after_delete` | action | — | `src/Services/BoardService.php:1467` |
| `sirsoft-board.board.after_group_change` | action | — | `src/Services/BoardGroupService.php:759` 외 1곳 |
| `sirsoft-board.board.after_menu_list` | action | — | `src/Services/BoardService.php:401` |
| `sirsoft-board.board.after_popular_list` | action | — | `src/Services/BoardService.php:934` |
| `sirsoft-board.board.after_public_list` | action | — | `src/Services/BoardService.php:431` |
| `sirsoft-board.board.after_public_show` | action | — | `src/Services/BoardService.php:459` |
| `sirsoft-board.board.after_remove_from_menu` | action | — | `src/Services/BoardService.php:2337` |
| `sirsoft-board.board.after_reorder` | action | — | `src/Services/BoardService.php:1923` |
| `sirsoft-board.board.after_stats` | action | — | `src/Services/BoardService.php:704` |
| `sirsoft-board.board.after_update` | action | — | `src/Services/BoardService.php:1279` |
| `sirsoft-board.board.before_add_to_menu` | action | — | `src/Services/BoardService.php:2256` |
| `sirsoft-board.board.before_bulk_members` | action | — | `src/Services/BoardService.php:2753` |
| `sirsoft-board.board.before_copy` | action | — | `src/Services/BoardService.php:1490` |
| `sirsoft-board.board.before_create` | action | — | `src/Services/BoardService.php:1003` |
| `sirsoft-board.board.before_delete` | action | — | `src/Services/BoardService.php:1379` |
| `sirsoft-board.board.before_menu_list` | action | — | `src/Services/BoardService.php:390` |
| `sirsoft-board.board.before_popular_list` | action | — | `src/Services/BoardService.php:921` |
| `sirsoft-board.board.before_public_list` | action | — | `src/Services/BoardService.php:419` |
| `sirsoft-board.board.before_public_show` | action | — | `src/Services/BoardService.php:449` |
| `sirsoft-board.board.before_remove_from_menu` | action | — | `src/Services/BoardService.php:2323` |
| `sirsoft-board.board.before_reorder` | action | — | `src/Services/BoardService.php:1905` |
| `sirsoft-board.board.before_stats` | action | — | `src/Services/BoardService.php:686` |
| `sirsoft-board.board.before_update` | action | — | `src/Services/BoardService.php:1207` |
| `sirsoft-board.board.bulk_members_validation_rules` | filter | — | `src/Http/Requests/Admin/BulkBoardMembersRequest.php:53` |
| `sirsoft-board.board.filter_copy_data` | filter | — | `src/Services/BoardService.php:1558` |
| `sirsoft-board.board.filter_create_data` | filter | — | `src/Services/BoardService.php:1006` |
| `sirsoft-board.board.filter_menu_data` | filter | — | `src/Services/BoardService.php:2286` |
| `sirsoft-board.board.filter_menu_list_result` | filter | — | `src/Services/BoardService.php:399` |
| `sirsoft-board.board.filter_popular_list_result` | filter | — | `src/Services/BoardService.php:932` |
| `sirsoft-board.board.filter_public_list_result` | filter | — | `src/Services/BoardService.php:429` |
| `sirsoft-board.board.filter_public_show_result` | filter | — | `src/Services/BoardService.php:457` |
| `sirsoft-board.board.filter_stats_result` | filter | — | `src/Services/BoardService.php:702` |
| `sirsoft-board.board.filter_update_data` | filter | — | `src/Services/BoardService.php:1212` |
| `sirsoft-board.board.posts.before_force_delete` | action | — | `src/Services/BoardService.php:1415` |
| `sirsoft-board.board.reorder_validation_rules` | filter | — | `src/Http/Requests/Admin/ReorderBoardsRequest.php:49` |
| `sirsoft-board.board.store_validation_rules` | filter | — | `src/Http/Requests/StoreBoardRequest.php:339` |
| `sirsoft-board.board.thumbnail_purge_validation_rules` | filter | — | `src/Http/Requests/Admin/BoardThumbnailPurgeRequest.php:36` |
| `sirsoft-board.board.update_validation_rules` | filter | — | `src/Http/Requests/UpdateBoardRequest.php:300` |
| `sirsoft-board.board_type.after_create` | action | — | `src/Services/BoardTypeService.php:49` |
| `sirsoft-board.board_type.after_delete` | action | — | `src/Services/BoardTypeService.php:114` |
| `sirsoft-board.board_type.after_update` | action | — | `src/Services/BoardTypeService.php:77` |
| `sirsoft-board.board_type.before_create` | action | — | `src/Services/BoardTypeService.php:43` |
| `sirsoft-board.board_type.before_delete` | action | — | `src/Services/BoardTypeService.php:110` |
| `sirsoft-board.board_type.before_update` | action | — | `src/Services/BoardTypeService.php:69` |
| `sirsoft-board.board_type.filter_create_data` | filter | — | `src/Services/BoardTypeService.php:45` |
| `sirsoft-board.board_type.filter_update_data` | filter | — | `src/Services/BoardTypeService.php:73` |
| `sirsoft-board.comment.after_blind` | action | — | `src/Services/CommentService.php:629` |
| `sirsoft-board.comment.after_create` | action | — | `src/Services/CommentService.php:451` |
| `sirsoft-board.comment.after_delete` | action | — | `src/Services/CommentService.php:580` |
| `sirsoft-board.comment.after_public_list` | action | — | `src/Services/CommentService.php:112` 외 1곳 |
| `sirsoft-board.comment.after_restore` | action | — | `src/Services/CommentService.php:677` |
| `sirsoft-board.comment.after_update` | action | — | `src/Services/CommentService.php:499` |
| `sirsoft-board.comment.after_user_list` | action | — | `src/Services/CommentService.php:726` |
| `sirsoft-board.comment.before_blind` | action | — | `src/Services/CommentService.php:620` |
| `sirsoft-board.comment.before_create` | action | — | `src/Services/CommentService.php:405` |
| `sirsoft-board.comment.before_delete` | action | — | `src/Services/CommentService.php:538` |
| `sirsoft-board.comment.before_public_list` | action | — | `src/Services/CommentService.php:77` 외 1곳 |
| `sirsoft-board.comment.before_restore` | action | — | `src/Services/CommentService.php:668` |
| `sirsoft-board.comment.before_update` | action | — | `src/Services/CommentService.php:475` |
| `sirsoft-board.comment.before_user_list` | action | — | `src/Services/CommentService.php:694` |
| `sirsoft-board.comment.filter_create_data` | filter | — | `src/Services/CommentService.php:408` |
| `sirsoft-board.comment.filter_public_list_result` | filter | — | `src/Services/CommentService.php:110` 외 1곳 |
| `sirsoft-board.comment.filter_update_data` | filter | — | `src/Services/CommentService.php:484` |
| `sirsoft-board.comment.filter_user_list_result` | filter | — | `src/Services/CommentService.php:724` |
| `sirsoft-board.comment.store_validation_rules` | filter | — | `src/Http/Requests/StoreCommentRequest.php:104` |
| `sirsoft-board.comment.update_validation_rules` | filter | — | `src/Http/Requests/UpdateCommentRequest.php:84` |
| `sirsoft-board.feed.filter_rss_items` | filter | — | `src/Services/BoardFeedService.php:188` |
| `sirsoft-board.group.after_access_change` | action | — | `src/Services/BoardGroupService.php:650` |
| `sirsoft-board.group.after_admins_change` | action | — | `src/Services/BoardGroupService.php:670` |
| `sirsoft-board.group.after_create` | action | — | `src/Services/BoardGroupService.php:481` |
| `sirsoft-board.group.after_delete` | action | — | `src/Services/BoardGroupService.php:766` |
| `sirsoft-board.group.after_reorder` | action | — | `src/Services/BoardGroupService.php:696` |
| `sirsoft-board.group.after_update` | action | — | `src/Services/BoardGroupService.php:528` 외 1곳 |
| `sirsoft-board.group.before_create` | action | — | `src/Services/BoardGroupService.php:442` |
| `sirsoft-board.group.before_delete` | action | — | `src/Services/BoardGroupService.php:717` |
| `sirsoft-board.group.before_update` | action | — | `src/Services/BoardGroupService.php:498` |
| `sirsoft-board.group.create_validation_rules` | filter | — | `src/Http/Requests/Admin/BoardGroup/StoreBoardGroupRequest.php:53` |
| `sirsoft-board.group.filter_create_data` | filter | — | `src/Services/BoardGroupService.php:443` |
| `sirsoft-board.group.filter_public_result` | filter | — | `src/Http/Controllers/User/BoardGroupController.php:68` |
| `sirsoft-board.group.filter_restriction_block_reason` | filter | — | `src/Services/BoardGroupService.php:925` |
| `sirsoft-board.group.filter_update_data` | filter | — | `src/Services/BoardGroupService.php:499` |
| `sirsoft-board.group.update_validation_rules` | filter | — | `src/Http/Requests/Admin/BoardGroup/UpdateBoardGroupRequest.php:52` |
| `sirsoft-board.guest_author.after_prune` | action | — | `src/Privacy/BoardGuestRetentionHandler.php:194` |
| `sirsoft-board.guest_author.before_prune` | action | — | `src/Privacy/BoardGuestRetentionHandler.php:188` |
| `sirsoft-board.permissions.after_create` | action | — | `src/Services/BoardService.php:1157` |
| `sirsoft-board.permissions.after_delete` | action | — | `src/Services/BoardService.php:1441` |
| `sirsoft-board.permissions.after_update` | action | — | `src/Services/BoardService.php:1252` |
| `sirsoft-board.permissions.read_roles_changed` | action | — | `src/Services/BoardGroupService.php:946` 외 1곳 |
| `sirsoft-board.post.after_adjacent` | action | — | `src/Services/PostService.php:1337` |
| `sirsoft-board.post.after_blind` | action | — | `src/Services/PostService.php:857` |
| `sirsoft-board.post.after_bulk_action` | action | — | `src/Services/PostService.php:1027` |
| `sirsoft-board.post.after_create` | action | — | `src/Services/PostService.php:521` |
| `sirsoft-board.post.after_delete` | action | — | `src/Services/PostService.php:787` |
| `sirsoft-board.post.after_new_list` | action | — | `src/Services/BoardNewService.php:204` |
| `sirsoft-board.post.after_popular_list` | action | — | `src/Services/BoardService.php:900` |
| `sirsoft-board.post.after_public_list` | action | — | `src/Services/PostService.php:290` |
| `sirsoft-board.post.after_public_show` | action | — | `src/Services/PostService.php:1217` |
| `sirsoft-board.post.after_recent_list` | action | — | `src/Services/BoardService.php:785` |
| `sirsoft-board.post.after_restore` | action | — | `src/Services/PostService.php:946` |
| `sirsoft-board.post.after_update` | action | — | `src/Services/PostService.php:633` |
| `sirsoft-board.post.after_user_activity_list` | action | — | `src/Services/PostService.php:2029` |
| `sirsoft-board.post.after_user_activity_stats` | action | — | `src/Services/PostService.php:2076` |
| `sirsoft-board.post.after_user_public_list` | action | — | `src/Services/PostService.php:2127` |
| `sirsoft-board.post.after_user_public_stats` | action | — | `src/Services/PostService.php:2169` |
| `sirsoft-board.post.before_adjacent` | action | — | `src/Services/PostService.php:1274` |
| `sirsoft-board.post.before_blind` | action | — | `src/Services/PostService.php:832` |
| `sirsoft-board.post.before_bulk_action` | action | — | `src/Services/PostService.php:987` |
| `sirsoft-board.post.before_copy_commit` | action | — | `src/Services/PostRelocationService.php:876` |
| `sirsoft-board.post.before_create` | action | — | `src/Services/PostService.php:469` |
| `sirsoft-board.post.before_create_commit` | action | — | `src/Services/PostService.php:504` |
| `sirsoft-board.post.before_delete` | action | — | `src/Services/PostService.php:708` |
| `sirsoft-board.post.before_move_commit` | action | — | `src/Services/PostRelocationService.php:682` |
| `sirsoft-board.post.before_new_list` | action | — | `src/Services/BoardNewService.php:119` |
| `sirsoft-board.post.before_popular_list` | action | — | `src/Services/BoardService.php:873` |
| `sirsoft-board.post.before_public_list` | action | — | `src/Services/PostService.php:261` |
| `sirsoft-board.post.before_public_show` | action | — | `src/Services/PostService.php:1182` |
| `sirsoft-board.post.before_recent_list` | action | — | `src/Services/BoardService.php:754` |
| `sirsoft-board.post.before_relocate` | action | — | `src/Services/PostRelocationService.php:538` |
| `sirsoft-board.post.before_restore` | action | — | `src/Services/PostService.php:899` |
| `sirsoft-board.post.before_update` | action | — | `src/Services/PostService.php:579` |
| `sirsoft-board.post.before_update_commit` | action | — | `src/Services/PostService.php:616` |
| `sirsoft-board.post.before_user_activity_list` | action | — | `src/Services/PostService.php:1977` |
| `sirsoft-board.post.before_user_activity_stats` | action | — | `src/Services/PostService.php:2047` |
| `sirsoft-board.post.before_user_public_list` | action | — | `src/Services/PostService.php:2104` |
| `sirsoft-board.post.before_user_public_stats` | action | — | `src/Services/PostService.php:2144` |
| `sirsoft-board.post.filter_adjacent_result` | filter | — | `src/Services/PostService.php:1335` |
| `sirsoft-board.post.filter_content_thumbnail` | filter | — | `src/Models/Post.php:149` |
| `sirsoft-board.post.filter_create_data` | filter | — | `src/Services/PostService.php:472` |
| `sirsoft-board.post.filter_list_cache_variant` | filter | — | `src/Support/PostQueryExtensions.php:143` |
| `sirsoft-board.post.filter_new_list_result` | filter | — | `src/Services/BoardNewService.php:203` |
| `sirsoft-board.post.filter_popular_list_result` | filter | — | `src/Services/BoardService.php:898` |
| `sirsoft-board.post.filter_public_list_result` | filter | — | `src/Services/PostService.php:288` |
| `sirsoft-board.post.filter_public_show_result` | filter | — | `src/Services/PostService.php:1215` |
| `sirsoft-board.post.filter_recent_list_result` | filter | — | `src/Services/BoardService.php:783` |
| `sirsoft-board.post.filter_relocate_block_reason` | filter | — | `src/Services/PostRelocationService.php:361` |
| `sirsoft-board.post.filter_update_data` | filter | — | `src/Services/PostService.php:584` |
| `sirsoft-board.post.filter_user_activity_list_result` | filter | — | `src/Services/PostService.php:2027` |
| `sirsoft-board.post.filter_user_activity_stats_result` | filter | — | `src/Services/PostService.php:2074` |
| `sirsoft-board.post.filter_user_public_list_result` | filter | — | `src/Services/PostService.php:2125` |
| `sirsoft-board.post.filter_user_public_stats_result` | filter | — | `src/Services/PostService.php:2167` |
| `sirsoft-board.post.list_query_extensions` | filter | — | `src/Support/PostQueryExtensions.php:73` |
| `sirsoft-board.post.store_validation_rules` | filter | — | `src/Http/Requests/StorePostRequest.php:147` |
| `sirsoft-board.post.update_validation_rules` | filter | — | `src/Http/Requests/UpdatePostRequest.php:106` |
| `sirsoft-board.reaction.after_react` | action | — | `src/Services/ReactionService.php:516` 외 1곳 |
| `sirsoft-board.reaction.after_user_list` | action | — | `src/Services/ReactionService.php:220` |
| `sirsoft-board.reaction.before_react` | action | — | `src/Services/ReactionService.php:469` |
| `sirsoft-board.reaction.before_user_list` | action | — | `src/Services/ReactionService.php:209` |
| `sirsoft-board.reaction.filter_user_list_result` | filter | — | `src/Services/ReactionService.php:218` |
| `sirsoft-board.report.after_blind_content` | action | — | `src/Services/ReportService.php:739` |
| `sirsoft-board.report.after_bulk_update_status` | action | — | `src/Services/ReportService.php:501` |
| `sirsoft-board.report.after_cancel` | action | — | `src/Services/ReportService.php:1690` |
| `sirsoft-board.report.after_create` | action | — | `src/Services/ReportService.php:300` |
| `sirsoft-board.report.after_delete` | action | — | `src/Services/ReportService.php:565` |
| `sirsoft-board.report.after_delete_content` | action | — | `src/Services/ReportService.php:912` |
| `sirsoft-board.report.after_restore_content` | action | — | `src/Services/ReportService.php:702` |
| `sirsoft-board.report.after_update_status` | action | — | `src/Services/ReportService.php:373` |
| `sirsoft-board.report.after_user_list` | action | — | `src/Services/ReportService.php:1626` |
| `sirsoft-board.report.before_bulk_update_status` | action | — | `src/Services/ReportService.php:389` |
| `sirsoft-board.report.before_cancel` | action | — | `src/Services/ReportService.php:1664` |
| `sirsoft-board.report.before_create` | action | — | `src/Services/ReportService.php:204` |
| `sirsoft-board.report.before_delete` | action | — | `src/Services/ReportService.php:560` |
| `sirsoft-board.report.before_update_status` | action | — | `src/Services/ReportService.php:328` |
| `sirsoft-board.report.before_user_list` | action | — | `src/Services/ReportService.php:1608` |
| `sirsoft-board.report.filter_create_data` | filter | — | `src/Services/ReportService.php:228` |
| `sirsoft-board.report.filter_user_list_result` | filter | — | `src/Services/ReportService.php:1624` |
| `sirsoft-board.roles.after_create` | action | — | `src/Services/BoardService.php:1137` |
| `sirsoft-board.roles.after_delete` | action | — | `src/Services/BoardService.php:1445` |
| `sirsoft-board.scrap.after_toggle` | action | — | `src/Services/PostScrapService.php:90` 외 4곳 |
| `sirsoft-board.scrap.after_user_list` | action | — | `src/Services/PostScrapService.php:189` |
| `sirsoft-board.scrap.before_toggle` | action | — | `src/Services/PostScrapService.php:78` |
| `sirsoft-board.scrap.before_user_list` | action | — | `src/Services/PostScrapService.php:183` |
| `sirsoft-board.scrap.filter_user_list_result` | filter | — | `src/Services/PostScrapService.php:187` |
| `sirsoft-board.search.post.index_should_update` | filter | — | `src/Models/Post.php:340` |
| `sirsoft-board.settings.after_bulk_apply` | action | — | `src/Services/BoardService.php:2655` |
| `sirsoft-board.settings.after_bulk_apply_aborted` | action | — | `src/Services/BoardService.php:2646` |
| `sirsoft-board.settings.before_bulk_apply` | action | — | `src/Services/BoardService.php:2542` |
| `sirsoft-board.user_post.store_validation_rules` | filter | — | `src/Http/Requests/User/StorePostRequest.php:194` |
| `sirsoft-board.user_post.update_validation_rules` | filter | — | `src/Http/Requests/User/UpdatePostRequest.php:142` |
<!-- @generated:hooks-published END -->

<!-- @intent START -->
`{도메인}.{동사}` 이름 규칙 안에서 4개 도메인(board/post/comment/report)이 전부 같은 3단
패턴(`before_*` → `filter_*_data` → `after_*`)을 반복합니다. 새 검증 규칙을 게시판별로 다르게
걸고 싶으면 `*.store_validation_rules`/`update_validation_rules` filter 를, 저장 직전 데이터를
가공하고 싶으면 `filter_*_data` 를, 저장 완료 후 부가 작업(알림·외부 연동)을 붙이고 싶으면
`after_*` action 을 잡습니다 — `before_*` 에서 예외를 던지면 저장 자체를 막을 수 있습니다.

글 저장에는 트랜잭션 **안** 훅이 둘 있습니다(1.2.3, 코어 7.1.5) — `sirsoft-board.post.before_create_commit(Post, slug, data, options)`·
`before_update_commit(Post, slug, data, snapshot)`. 글 ID 가 정해지고 첨부가 연결된 뒤, 커밋 앞에서 돕니다. 확장이 같은 트랜잭션에
자기 데이터를 저장하는 자리라 리스너는 `'sync' => true` 로 구독하고(아니면 커밋 뒤에 돈다), 예외를 던지면 글·첨부 연결·옮긴 파일까지
모두 되돌아갑니다(파일은 코어 `StorageTransaction`). 커밋 전이라 외부 호출·알림은 `after_*` 에서 합니다.

**본문 미디어(1.2.3, 코어 7.1.5)** — 편집기 본문 이미지·동영상·오디오의 업로드·영구 삭제는 코어 본문 미디어 골격이
돌리므로 게시판 첨부 훅(`sirsoft-board.attachment.*`)이 아니라 **코어 공용 훅** `core.content_media.before_upload` →
`filter_upload_file` → `after_upload`, `core.content_media.before_delete` 가 발화합니다. 마지막 인자 `ContentMediaContext` 의
`extension` 이 `sirsoft-board`, `documentType` 이 `post`, `scope` 가 게시판 슬러그, `documentId` 가 글 번호(업로드 때는 null)입니다.
`before_delete` 는 영구 삭제 직전에만(첨부 정리 명령의 임시 정리·소프트 삭제 정리·보유기간 파기, 게시판 영구 삭제, 문의 샘플 글 영구 삭제) 행마다 한 번 발화하고, 본문에서 빠진 미디어의
소프트 삭제(휴지통) 때는 발화하지 않습니다. 계약은 코어 [`docs/extension/content-media.md`](../../../../docs/extension/content-media.md).
편집 화면의 업로드 계약은 표준 계약 엔드포인트 `GET boards/{slug}/content-media/target`(관리자 `admin/board/{slug}/content-media/target`)이
내고, 글쓰기 폼 메타 `content_media` 는 같은 값을 호환으로 계속 싣습니다.

`sirsoft-board.post.filter_content_thumbnail`/`sirsoft-board.search.post.index_should_update`
두 필터는 Model(`Post.php`) 안에서 직접 발행되는 예외적인 자리입니다 — Service 를 거치지 않는
지연 평가(썸네일 추출, 검색 색인 갱신 여부 판단)라 Model 이 직접 훅을 겁니다.

개인정보 보유기간 핸들러 두 개(`src/Privacy/`)는 코어 prune 훅 규약(7.0.7)을 따라
처리 전후로 `sirsoft-board.author_ip.before_prune`(보존일) / `.after_prune`(보존일, 건수),
`sirsoft-board.guest_author.before_prune` / `.after_prune` 을 발행합니다. **`--dry-run` 에서는
발행하지 않습니다** — 리허설에서 리스너가 돌았다고 착각하지 않도록 실제 처리 때만 발행합니다.
비회원 삭제 모드는 게시판 삭제 경로를 지나므로 `sirsoft-board.post.after_delete`·
`sirsoft-board.comment.after_delete` 가 `trigger_type=system` 행에 대해 발화하지만
**`before_delete` 는 발화하지 않습니다**(무인 배치에 본인인증 정책이 걸리면 법정 파기가 멈춤).

`sirsoft-board.board.posts.before_force_delete` 는 게시판 영구 삭제 직전 1,000건 묶음마다
`($board, array $postIds, string $postType)` 로 발화합니다. 셋째 인자 `$postType` 은 글 모델 타입
(다형 참조 type)입니다 — 글을 다형 참조로 가리키는 확장(이커머스 문의 등)은 게시판 클래스 이름을 스스로
적지 말고 이 값으로 자기 참조를 가려 지웁니다.

**조회 결과 훅 (1.2.1)** — 사용자 조회 19곳이 `before_{op}` → `filter_{op}_result` → `after_{op}` 세 훅을 발행합니다.
인자는 `(값, 요청 정보)` 이고 요청 정보에는 `user`(비회원은 `null`)·`locale` 과 아래 경로별 값이 들어 있습니다.
`after_*` 는 결과 훅이 돌려준 값을 받습니다. 결과 훅은 Service 에서, 캐시를 읽은 뒤·열람 권한 거르기 뒤에 발행하므로
리스너가 결과를 바꿔도 공용 캐시는 그대로이고, 리스너는 이미 걸러진 목록을 받습니다.

| 조회(API) | 훅 이름 (`sirsoft-board.` 생략) | 값 타입 | 경로별 값 |
|---|---|---|---|
| 게시판 메뉴 `boards/board-menu` | `board.*_menu_list` | 게시판 컬렉션(id·name·slug·display_order·created_at, 복제본) | — |
| 게시판 목록 `boards` | `board.*_public_list` | 게시판 컬렉션 | `recent_posts_limit` |
| 게시판 정보 `boards/{slug}` | `board.*_public_show` | 게시판 모델 | `slug` |
| 게시판 통계 `boards/stats` | `board.*_stats` | 배열 | — |
| 최근 게시글 `boards/posts/recent` | `post.*_recent_list` | 배열(묶음 요청이면 `{board, posts}` 묶음 배열) | `limit`, `boards`(요청한 게시판 slug 배열, 지정 없으면 `null`), `group`(게시판별 묶음 여부) |
| 인기 게시판 `boards/popular-boards` | `board.*_popular_list` | 배열 | `limit` |
| 인기 게시글 `boards/popular` | `post.*_popular_list` | 배열 | `period`, `limit` |
| 게시글 목록 `boards/{slug}/posts` | `post.*_public_list` | 페이지네이터 | `board`, `filters`, `with_trashed` |
| 게시글 상세 `boards/{slug}/posts/{id}` (비밀번호 확인 응답 2곳 포함) | `post.*_public_show` | 게시글 모델 | `board`, `post_id` |
| 이전/다음 글 `…/posts/{id}/navigation` | `post.*_adjacent` | 배열 `{prev, next}` | `board`, `post_id`, `filters` |
| 댓글 목록 `…/posts/{id}/comments`·상세 화면 댓글 | `comment.*_public_list` | 댓글 컬렉션 | `board`, `post_id`, `paginated` |
| 내 활동 `me/board-activities` | `post.*_user_activity_list` | 페이지네이터 | `subject_user_id`, `filters` |
| 내 활동 통계 `me/activity-stats` | `post.*_user_activity_stats` | 배열 | `subject_user_id` |
| 내 댓글 `me/my-comments` | `comment.*_user_list` | 페이지네이터 | `subject_user_id`, `filters` |
| 회원 작성글 `users/{user}/posts` | `post.*_user_public_list` | 페이지네이터 | `subject_user_id`, `filters` |
| 회원 통계 `users/{user}/posts/stats` | `post.*_user_public_stats` | 배열 | `subject_user_id` |
| 내 스크랩 `me/scraps` | `scrap.*_user_list` | 페이지네이터 | `subject_user_id`, `search`, `search_field` |
| 내 반응 `me/reactions` | `reaction.*_user_list` | 페이지네이터 | `subject_user_id`, `filters` |
| 내 신고 `me/reports` | `report.*_user_list` | 페이지네이터 | `subject_user_id`, `filters` |

- 리스너는 **같은 타입의 새 값**을 돌려줍니다. 컬렉션은 `map()`·`reverse()` 로, 페이지네이터는 `through()`·`setCollection()` 으로 고칩니다. 모델을 고칠 때는 복제해서 고칩니다 — 캐시가 같은 인스턴스를 돌려주는 저장소에서는 제자리 수정이 같은 요청의 다음 호출에 남습니다(메뉴는 Service 가 복제본을 넘깁니다).
- 페이지네이터에서 항목을 빼도 `total`·`last_page` 는 그대로입니다. 결과 훅은 변환·재정렬·주석 용도이고 목록을 좁히는 용도가 아닙니다.
- 게시글 상세 결과 훅은 상세 화면과 비밀번호 확인 응답(글·원글 비밀번호) 두 곳에서도 발행됩니다. 이전/다음 글은 컨트롤러가 미리 빈 값으로 답하는 경우(공지·답글·없는 글)에는 발행되지 않습니다. 단건 조회에서 대상이 없으면 `before_*` 만 발행합니다.
- 관리자 화면 조회(관리자 게시글 목록·상세·댓글)는 이 훅을 발행하지 않습니다. 첨부 내려받기·미리보기는 파일 응답이라 결과 훅이 없고, 내려받은 뒤 `attachment.after_download` 를 씁니다.
- `board.filter_menu_data` 는 **관리자 메뉴**를 만들 때의 데이터 필터이고, 사용자 메뉴 결과는 `board.filter_menu_list_result` 입니다.
- 서버 훅은 어느 화면이 불렀는지 모릅니다. 리스너를 걸면 같은 API 를 쓰는 모든 화면(PC 상단 메뉴·모바일 메뉴·마이페이지 게시판 선택칸·검색엔진용 페이지)이 함께 바뀝니다. 한 템플릿의 한 화면에서만 순서를 바꾸려면 레이아웃의 데이터 바인딩에서 정렬하세요 — 예: 목록 반복의 원본을 `{{[...(boards.data ?? [])].reverse()}}` 로 지정하면 그 화면만 뒤집히고 다른 화면·캐시에는 영향이 없습니다.

**게시판 표시 순서 (1.2.1)** — `sirsoft-board.board.before_reorder(array $boardIds)` / `after_reorder(array $boardIds, array $before)` 를 발행합니다.
`$boardIds` 는 새 순서의 전체 게시판 id, `$before` 는 바꾸기 전 `id => 표시 순서` 입니다. `after_reorder` 는 저장이 커밋된 뒤에 발행됩니다.
순서 저장 검증 규칙은 `sirsoft-board.board.reorder_validation_rules` 필터로 늘릴 수 있습니다.

### 목록 쿼리 확장 훅 (1.2.1)

**`sirsoft-board.post.list_query_extensions`** (filter) — 확장이 게시글 목록 성격의 쿼리에 조건을 더하는 자리입니다.
리스너는 받은 배열에 **조건 함수** `fn (Builder $query, array $context): void` 를 더해 돌려줍니다. 게시판은 자기 조건
(게시판·공지·원글·권한 범위·삭제·필터·검색)을 다 건 **뒤에** 조건 함수를 붙이므로 확장은 결과를 **좁히기만** 합니다.
코어 회원 목록의 `core.user.list_query_extensions` 와 같은 방식입니다. 호출할 수 없는 원소는 버리고 경고 로그를 남깁니다.
리스너가 하나도 없으면 훅을 부르지 않으며 쿼리도 늘지 않습니다.

`$context` 배열:

| 키 | 값 |
|---|---|
| `context` | 목록 구분값 (아래 표) |
| `audience` | `user` \| `admin` — 관리자 글 관리 목록·관리자 대시보드는 `admin` |
| `board` | `?Board` — 여러 게시판을 다루는 맥락에서는 `null` |
| `board_ids` | `?list<int>` — 통합검색의 대상 게시판 id (그 외 `null`) |
| `user` | `?User` — 현재 인증 사용자 (비회원·사이트맵은 `null`) |
| `locale` | 현재 화면 언어 (사이트맵은 기본 언어) |
| `subject_user_id` | `?int` — 마이페이지·회원 프로필의 「그 회원」 |

| 구분값 | 조회 | 비고 |
|---|---|---|
| `list` | 게시글 목록의 원글 | 사용자·관리자 목록 공통(`audience` 로 구분) |
| `notice` | 게시글 목록 첫 페이지의 공지 | |
| `reply` | 목록에서 원글 아래 이어 그리는 답글 줄, 관리자 목록의 답글 검색 | |
| `thread` | 게시글 상세의 답글 스레드(원글 아래 모든 깊이) | 사용자·관리자 상세 공통(`audience` 로 구분). 숨긴 답글 아래 답글은 이어 읽지 않습니다 |
| `count` | 게시글 목록의 전체 건수(페이지 수) | **`list` 와 같은 조건을 걸어야** 건수와 페이지 수가 맞습니다 |
| `adjacent` | 상세의 이전/다음 글 | 이전/다음을 찾는 모든 쿼리(정렬 동률 비교·작성일 최댓값/최솟값 서브쿼리)에 걸립니다 |
| `search_across` | 통합검색의 게시글 목록·커서 목록·탭 배지 건수 | 셋이 같은 집합입니다 |
| `recent` | 홈 최근 게시글 | 게시판별 최신 글을 합치기 **전** 게시판마다 걸립니다 |
| `popular` | 인기 게시글 | 작성자·첨부 조인이 있어 **컬럼을 한정**해야 합니다 |
| `board_recent` | 게시판 목록 API 의 게시판별 최근 글 | |
| `user_activity` | 마이페이지 「내 글」·「댓글 단 글」, 회원 프로필 작성글 | 「댓글 단 글」은 조인이 있어 컬럼을 한정해야 합니다 |
| `user_stats` | 마이페이지 활동 통계·회원 프로필 통계의 게시글 수 | 댓글 수에는 걸리지 않습니다 |
| `admin_dashboard` | 관리자 대시보드 최근 게시글 | `audience=admin` |
| `sitemap` | 사이트맵의 게시글 URL | 요청이 없는 생성이라 `user` 가 없고 언어는 기본 언어입니다 |

**`sirsoft-board.post.filter_list_cache_variant`** (filter) — 위 훅으로 결과를 사람·언어마다 다르게 좁히는 확장이 **같은 축**을
목록 캐시 키에 넣는 자리입니다. 리스너는 받은 배열에 축 값(문자열·정수)을 더해 돌려줍니다. 값이 있으면 키 끝에 접미사가 붙고,
비어 있으면 키는 그대로입니다. 캐시 태그는 그대로라 글 작성·삭제·블라인드 때 비우는 방식도 같습니다.
`$context` 는 `cache`(아래 7개 중 하나)·`board_id`·`audience`·`user`·`locale` 입니다.

| `cache` | 캐시 |
|---|---|
| `normal_count` | 게시글 목록 전체 건수 |
| `adjacent` | 이전/다음 글 |
| `user_activities_total` | 마이페이지 활동 총 건수 |
| `user_activity_stats` | 마이페이지 활동 통계 |
| `user_public_stats` | 회원 프로필 통계 |
| `recent` | 홈 최근 게시글 |
| `popular` | 인기 게시글 |

> `list_query_extensions` 로 결과를 사람·언어마다 다르게 좁히면 **같은 축을 `filter_list_cache_variant` 로 반드시 돌려줍니다.**
> 돌려주지 않으면 먼저 연 사람의 건수·이전/다음·최근/인기 글이 캐시에 남아 다른 사람에게 보입니다.

리스너 규칙:

- 컬럼은 `$query->qualifyColumn('category')` 처럼 **테이블을 붙여** 씁니다 — `popular`·`user_activity` 는 다른 테이블과 조인합니다.
- 다른 테이블을 볼 때는 `whereIn(컬럼, 서브쿼리)` 를 씁니다. 글마다 판정하는 `whereHas` 는 목록 성능을 리스너에 묶습니다.
- 운영자가 확장 조건 없이 전부 봐야 하는 화면이면 `audience === 'admin'` 일 때 조건을 걸지 않습니다.
- 여러 게시판을 다루는 맥락(`recent`·`popular`·`search_across`·`user_activity`·`user_stats`·`admin_dashboard`)에서 특정 게시판만
  좁히려면 조건 안에서 게시판을 가립니다 — 예: `where(board_id 가 대상이 아님 OR 분류 조건)`.

확장 조건이 **반영되지 않는** 값:

- 저장된 총계 — 게시판 카드의 「글 N개」(게시판 글 수), 홈 통계, 인기 게시판, 일별 게시판 통계. 쿼리가 아니라 저장된 숫자입니다.
- 스크랩·반응 목록 — 회원이 직접 담은 항목이라 좁히면 담은 글이 사라진 것처럼 보입니다.
- 사이트맵 캐시와 검색엔진용 화면 캐시 — 사이트맵은 요청 없이 한 번 만들어 모든 언어에 같은 파일을 냅니다. 검색엔진용 화면 캐시는
  주소·언어로 이미 나뉩니다.
- 댓글 목록 — 게시글이 아니라 댓글을 다루는 목록입니다.

예제 — 분류가 `English` 인 글은 영어 화면에서만, 그 밖의 글은 영어가 아닌 화면에서만 보입니다(게시판 `lang-board` 한정):

```php
class LanguageBoardListener implements HookListenerInterface
{
    public static function getSubscribedHooks(): array
    {
        return [
            'sirsoft-board.post.list_query_extensions' => ['method' => 'extensions', 'type' => 'filter'],
            'sirsoft-board.post.filter_list_cache_variant' => ['method' => 'variant', 'type' => 'filter'],
        ];
    }

    public function handle(...$args): void {}

    public function extensions(array $extensions, array $context): array
    {
        if ($context['audience'] === 'admin' || $context['context'] === 'sitemap') {
            return $extensions; // 관리자·사이트맵은 전부 보인다
        }

        $boardId = $this->boardRepository->findBySlug('lang-board')?->id;
        $isEnglish = $context['locale'] === 'en';

        $extensions[] = function (Builder $query) use ($boardId, $isEnglish) {
            $board = $query->qualifyColumn('board_id');
            $category = $query->qualifyColumn('category');

            $query->where(fn ($w) => $w->where($board, '<>', $boardId)->orWhere(
                fn ($l) => $isEnglish
                    ? $l->where($category, 'English')
                    : $l->where(fn ($n) => $n->where($category, '<>', 'English')->orWhereNull($category))
            ));
        };

        return $extensions;
    }

    public function variant(array $parts, array $context): array
    {
        $parts[] = $context['locale']; // 위 조건이 언어마다 다르므로 캐시도 언어로 나눈다

        return $parts;
    }
}
```

### 이커머스 문의 게시판 요청에 답하기 (1.3.3)

이커머스가 필터 훅 `sirsoft-ecommerce.inquiry.ensure_board` 로 상품 문의 게시판을 요청하면 `EcommerceInquiryHookListener::ensureBoard` 가 답합니다.
주소 이름 `product-inquiry` 게시판이 있으면 그대로 쓰고, 없으면 `ProductInquiryBoardDefinition` 의 정의(비밀글 전용, 답변 1단)로 만듭니다.
앞선 리스너가 이미 주소 이름을 돌려줬으면 건드리지 않고, 만들지 못하면 예외 대신 `null` 로 답합니다. 샘플 시더도 같은 정의를 씁니다.
### 게시판 그룹 훅 (1.3.3)

- 액션: `sirsoft-board.group.before_create|after_create|before_update|after_update|before_delete|after_delete|after_access_change|after_admins_change|after_reorder`, `sirsoft-board.board.after_group_change($board, ?int $oldGroupId, ?int $newGroupId)`.
- 필터: `sirsoft-board.group.create_validation_rules|update_validation_rules|filter_create_data|filter_update_data|filter_public_result`.
- **`sirsoft-board.group.filter_restriction_block_reason`** `(null|array $reason, Collection<int, Board> $boards)` — 게시판을 접근 제한 그룹에 넣거나, 게시판이 든 그룹의 제한을 켜거나, 그룹 삭제에서 제한 그룹으로 옮길 때 부릅니다. `['label' => '사유']` 를 돌려주면 저장이 422 로 거부되고 사유가 그 칸의 오류로 보입니다. 이미 사유가 있으면 그대로 넘깁니다. 게시판 읽기 판정을 거치지 않고 글을 보이는 확장(예: 이커머스 상품 문의)이 자기 게시판을 지키는 데 씁니다.
- 그룹 제한·명단·소속이 바뀌면 이 모듈은 소속 게시판마다 기존 `sirsoft-board.permissions.read_roles_changed` 를 냅니다. 읽기 범위를 캐시하는 확장은 그 훅 하나만 구독하면 됩니다.
<!-- @intent END -->

## 구독 훅

<!-- @generated:hooks-subscribed START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 훅 이름 | 유형 | 리스너 | 메서드 | 우선순위 |
|---|---|---|---|---|
| `core.activity_log.filter_description_params` | filter | `ActivityLogDescriptionResolver` | `resolveDescriptionParams` | 10 |
| `core.field.filter_definitions` | filter | `GuestAuthorFieldDefinitionListener` | `applyBoardSettings` | 10 |
| `core.field.filter_sets` | filter | `PostFieldSetListener` | `registerSets` | 10 |
| `core.field_definition.after_delete` | action | `PostFieldSetListener` | `resetBoardOrder` | 10 |
| `core.field_definition.filter_values_count` | filter | `PostFieldSetListener` | `countFilePosts` | 10 |
| `core.field_definition.store_validation_rules` | filter | `PostFieldSetListener` | `storeRules` | 10 |
| `core.field_definition.update_validation_rules` | filter | `PostFieldSetListener` | `updateRules` | 10 |
| `core.module_settings.after_save` | action (미선언) | `SeoBoardSettingsCacheListener` | `onModuleSettingsSave` | 20 |
| `core.module_settings.before_save` | action (미선언) | `SeoBoardSettingsCacheListener` | `rememberSitemapToggles` | 20 |
| `core.notification.filter_default_definitions` | filter | `BoardNotificationDataListener` | `contributeDefaultDefinitions` | 20 |
| `core.permission.filter_self_scope_access` | filter | `BoardGroupScopeListener` | `allows` | 10 |
| `core.permission.filter_self_scope_query` | filter | `BoardGroupScopeListener` | `extendQuery` | 10 |
| `core.permission.scope_enforcement_ledger` | filter | `BoardScopeLedgerListener` | `addLedgerEntries` | 10 |
| `core.privacy.retention_handlers` | filter | `PrivacyRetentionHandlerListener` | `addBoardHandlers` | 20 |
| `core.required_fields.filter_exempt_routes` | filter | `ExemptRequiredFieldsRoutesListener` | `exemptRoutes` | 10 |
| `core.role.after_sync_permissions` | action (미선언) | `SeoBoardCacheListener` | `onRolePermissionsSynced` | 20 |
| `core.role.after_sync_permissions` | action (미선언) | `SeoBoardRegenerateListener` | `onRolePermissionsSynced` | 20 |
| `core.role.before_delete` | action (미선언) | `BoardGroupLifecycleListener` | `handleRoleBeforeDelete` | 20 |
| `core.search.build_response` | filter | `SearchPostsListener` | `buildPostsResponse` | 10 |
| `core.search.index_validation_rules` | filter | `SearchPostsListener` | `addValidationRules` | 10 |
| `core.search.results` | filter | `SearchPostsListener` | `searchPosts` | 10 |
| `core.seo.filter_view_data` | filter | `BoardFeedHeadLinkListener` | `addFeedLink` | 10 |
| `core.shell.filter_head_tags` | filter | `BoardFeedHeadLinkListener` | `addShellFeedLink` | 10 |
| `core.thumbnail.filter_source_providers` | filter | `ThumbnailServingListener` | `addSourceProviders` | 10 |
| `core.thumbnail.filter_url_patterns` | filter | `ThumbnailServingListener` | `addUrlPatterns` | 10 |
| `core.user.before_delete` | action (미선언) | `BoardGroupLifecycleListener` | `handleUserBeforeDelete` | 20 |
| `core.user.before_delete` | action (미선언) | `UserDeleteCleanupListener` | `handleUserDelete` | 20 |
| `core.user.display_name_changed` | action (미선언) | `SeoBoardCacheListener` | `onUserDisplayNameChanged` | 20 |
| `core.user.filter_resource_data` | filter | `UserNotificationSettingsListener` | `filterResourceData` | 10 |
| `core.user.filter_resource_data` | filter | `UserReactionInfoListener` | `injectReactionSummary` | 31 |
| `core.user.filter_resource_data` | filter | `UserScrapInfoListener` | `injectScrapSummary` | 30 |
| `sirsoft-board.attachment.after_delete` | action (미선언) | `BoardActivityLogListener` | `handleAttachmentAfterDelete` | 20 |
| `sirsoft-board.attachment.after_delete` | action (미선언) | `PostAttachmentCountSyncListener` | `syncAttachmentsCount` | 10 |
| `sirsoft-board.attachment.after_download` | action (미선언) | `BoardActivityLogListener` | `handleAttachmentAfterDownload` | 20 |
| `sirsoft-board.attachment.after_link` | action (미선언) | `PostAttachmentCountSyncListener` | `syncAttachmentsCount` | 10 |
| `sirsoft-board.attachment.after_upload` | action (미선언) | `BoardActivityLogListener` | `handleAttachmentAfterUpload` | 20 |
| `sirsoft-board.attachment.after_upload` | action (미선언) | `PostAttachmentCountSyncListener` | `syncAttachmentsCount` | 10 |
| `sirsoft-board.board.after_add_to_menu` | action (미선언) | `BoardActivityLogListener` | `handleBoardAfterAddToMenu` | 20 |
| `sirsoft-board.board.after_copy` | action (미선언) | `BoardActivityLogListener` | `handleBoardAfterCopy` | 20 |
| `sirsoft-board.board.after_copy` | action (미선언) | `SeoBoardCacheListener` | `onBoardCopied` | 20 |
| `sirsoft-board.board.after_copy` | action (미선언) | `SeoBoardRegenerateListener` | `onBoardCopied` | 20 |
| `sirsoft-board.board.after_create` | action (미선언) | `BoardActivityLogListener` | `handleBoardAfterCreate` | 20 |
| `sirsoft-board.board.after_delete` | action (미선언) | `BoardActivityLogListener` | `handleBoardAfterDelete` | 20 |
| `sirsoft-board.board.after_delete` | action (미선언) | `BoardNewSyncListener` | `forgetBoard` | 10 |
| `sirsoft-board.board.after_delete` | action (미선언) | `SeoBoardCacheListener` | `onBoardDelete` | 20 |
| `sirsoft-board.board.after_group_change` | action (미선언) | `BoardGroupLifecycleListener` | `handleBoardAfterGroupChange` | 20 |
| `sirsoft-board.board.after_group_change` | action (미선언) | `SeoBoardCacheListener` | `onGroupChange` | 20 |
| `sirsoft-board.board.after_remove_from_menu` | action (미선언) | `BoardActivityLogListener` | `handleBoardAfterRemoveFromMenu` | 20 |
| `sirsoft-board.board.after_reorder` | action (미선언) | `BoardActivityLogListener` | `handleBoardAfterReorder` | 20 |
| `sirsoft-board.board.after_reorder` | action (미선언) | `SeoBoardCacheListener` | `onBoardReorder` | 20 |
| `sirsoft-board.board.after_update` | action (미선언) | `BoardActivityLogListener` | `handleBoardAfterUpdate` | 20 |
| `sirsoft-board.board.after_update` | action (미선언) | `SeoBoardCacheListener` | `onBoardUpdate` | 20 |
| `sirsoft-board.board.after_update` | action (미선언) | `SeoBoardRegenerateListener` | `onBoardUpdate` | 20 |
| `sirsoft-board.board.copy_failed` | action (미선언) | `BoardActivityLogListener` | `handleBoardCopyFailed` | 20 |
| `sirsoft-board.board.posts.before_force_delete` | action (미선언) | `SeoBoardCacheListener` | `onBoardPostsForceDelete` | 20 |
| `sirsoft-board.board_type.after_create` | action (미선언) | `BoardActivityLogListener` | `handleBoardTypeAfterCreate` | 20 |
| `sirsoft-board.board_type.after_delete` | action (미선언) | `BoardActivityLogListener` | `handleBoardTypeAfterDelete` | 20 |
| `sirsoft-board.board_type.after_update` | action (미선언) | `BoardActivityLogListener` | `handleBoardTypeAfterUpdate` | 20 |
| `sirsoft-board.comment.after_blind` | action (미선언) | `BoardActivityLogListener` | `handleCommentAfterBlind` | 20 |
| `sirsoft-board.comment.after_blind` | action (미선언) | `BoardCommentsCountSyncListener` | `syncCommentsCount` | 10 |
| `sirsoft-board.comment.after_blind` | action (미선언) | `SeoBoardCacheListener` | `onCommentChange` | 20 |
| `sirsoft-board.comment.after_create` | action (미선언) | `BoardActivityLogListener` | `handleCommentAfterCreate` | 20 |
| `sirsoft-board.comment.after_create` | action (미선언) | `BoardCommentsCountSyncListener` | `syncCommentsCount` | 10 |
| `sirsoft-board.comment.after_create` | action (미선언) | `BoardNewSyncListener` | `recordComment` | 10 |
| `sirsoft-board.comment.after_create` | action (미선언) | `CommentReplySyncListener` | `syncRepliesCount` | 10 |
| `sirsoft-board.comment.after_create` | action (미선언) | `PostCountSyncListener` | `syncCommentsCount` | 10 |
| `sirsoft-board.comment.after_create` | action (미선언) | `SeoBoardCacheListener` | `onCommentChange` | 20 |
| `sirsoft-board.comment.after_delete` | action (미선언) | `BoardActivityLogListener` | `handleCommentAfterDelete` | 20 |
| `sirsoft-board.comment.after_delete` | action (미선언) | `BoardCommentsCountSyncListener` | `syncCommentsCount` | 10 |
| `sirsoft-board.comment.after_delete` | action (미선언) | `CommentReplySyncListener` | `syncRepliesCount` | 10 |
| `sirsoft-board.comment.after_delete` | action (미선언) | `PostCountSyncListener` | `syncCommentsCount` | 10 |
| `sirsoft-board.comment.after_delete` | action (미선언) | `SeoBoardCacheListener` | `onCommentChange` | 20 |
| `sirsoft-board.comment.after_restore` | action (미선언) | `BoardActivityLogListener` | `handleCommentAfterRestore` | 20 |
| `sirsoft-board.comment.after_restore` | action (미선언) | `BoardCommentsCountSyncListener` | `syncCommentsCount` | 10 |
| `sirsoft-board.comment.after_restore` | action (미선언) | `CommentReplySyncListener` | `syncRepliesCount` | 10 |
| `sirsoft-board.comment.after_restore` | action (미선언) | `PostCountSyncListener` | `syncCommentsCount` | 10 |
| `sirsoft-board.comment.after_restore` | action (미선언) | `SeoBoardCacheListener` | `onCommentChange` | 20 |
| `sirsoft-board.comment.after_update` | action (미선언) | `BoardActivityLogListener` | `handleCommentAfterUpdate` | 20 |
| `sirsoft-board.comment.after_update` | action (미선언) | `SeoBoardCacheListener` | `onCommentChange` | 20 |
| `sirsoft-board.group.after_access_change` | action (미선언) | `BoardGroupLifecycleListener` | `handleGroupAfterAccessChange` | 20 |
| `sirsoft-board.group.after_access_change` | action (미선언) | `SeoBoardCacheListener` | `onGroupChange` | 20 |
| `sirsoft-board.group.after_admins_change` | action (미선언) | `BoardGroupLifecycleListener` | `handleGroupAfterAdminsChange` | 20 |
| `sirsoft-board.group.after_create` | action (미선언) | `BoardGroupLifecycleListener` | `handleGroupAfterCreate` | 20 |
| `sirsoft-board.group.after_create` | action (미선언) | `SeoBoardCacheListener` | `onGroupChange` | 20 |
| `sirsoft-board.group.after_delete` | action (미선언) | `BoardGroupLifecycleListener` | `handleGroupAfterDelete` | 20 |
| `sirsoft-board.group.after_delete` | action (미선언) | `SeoBoardCacheListener` | `onGroupChange` | 20 |
| `sirsoft-board.group.after_reorder` | action (미선언) | `SeoBoardCacheListener` | `onGroupChange` | 20 |
| `sirsoft-board.group.after_update` | action (미선언) | `BoardGroupLifecycleListener` | `handleGroupAfterUpdate` | 20 |
| `sirsoft-board.group.after_update` | action (미선언) | `SeoBoardCacheListener` | `onGroupChange` | 20 |
| `sirsoft-board.notification.channels` | filter | `BoardNotificationChannelListener` | `filterChannels` | 10 |
| `sirsoft-board.notification.extract_data` | filter | `BoardNotificationDataListener` | `extractData` | 20 |
| `sirsoft-board.notification.personalize_data` | filter | `BoardNotificationDataListener` | `personalizeBoardData` | 20 |
| `sirsoft-board.permissions.read_roles_changed` | action (미선언) | `SeoBoardCacheListener` | `onBoardReadRolesChanged` | 20 |
| `sirsoft-board.permissions.read_roles_changed` | action (미선언) | `SeoBoardRegenerateListener` | `onBoardReadRolesChanged` | 20 |
| `sirsoft-board.post.after_blind` | action (미선언) | `BoardActivityLogListener` | `handlePostAfterBlind` | 20 |
| `sirsoft-board.post.after_blind` | action (미선언) | `BoardPostsCountSyncListener` | `syncPostsCount` | 10 |
| `sirsoft-board.post.after_blind` | action (미선언) | `SeoBoardCacheListener` | `onPostUpdate` | 20 |
| `sirsoft-board.post.after_blind` | action (미선언) | `SeoBoardRegenerateListener` | `onPostChange` | 20 |
| `sirsoft-board.post.after_bulk_action` | action (미선언) | `SeoBoardCacheListener` | `onBulkActionEnd` | 20 |
| `sirsoft-board.post.after_copy` | action (미선언) | `BoardActivityLogListener` | `handlePostAfterCopy` | 20 |
| `sirsoft-board.post.after_copy` | action (미선언) | `BoardCommentsCountSyncListener` | `syncOnCopy` | 10 |
| `sirsoft-board.post.after_copy` | action (미선언) | `BoardPostsCountSyncListener` | `syncOnCopy` | 10 |
| `sirsoft-board.post.after_copy` | action (미선언) | `SeoBoardCacheListener` | `onPostCopy` | 20 |
| `sirsoft-board.post.after_create` | action (미선언) | `BoardActivityLogListener` | `handlePostAfterCreate` | 20 |
| `sirsoft-board.post.after_create` | action (미선언) | `BoardNewSyncListener` | `recordPost` | 10 |
| `sirsoft-board.post.after_create` | action (미선언) | `BoardPostsCountSyncListener` | `syncPostsCount` | 10 |
| `sirsoft-board.post.after_create` | action (미선언) | `PostReplySyncListener` | `syncRepliesCount` | 10 |
| `sirsoft-board.post.after_create` | action (미선언) | `SeoBoardCacheListener` | `onPostCreate` | 20 |
| `sirsoft-board.post.after_create` | action (미선언) | `SeoBoardRegenerateListener` | `onPostChange` | 20 |
| `sirsoft-board.post.after_delete` | action (미선언) | `BoardActivityLogListener` | `handlePostAfterDelete` | 20 |
| `sirsoft-board.post.after_delete` | action (미선언) | `BoardCommentsCountSyncListener` | `syncCommentsCountForPost` | 10 |
| `sirsoft-board.post.after_delete` | action (미선언) | `BoardPostsCountSyncListener` | `syncPostsCount` | 10 |
| `sirsoft-board.post.after_delete` | action (미선언) | `PostReplySyncListener` | `syncRepliesCount` | 10 |
| `sirsoft-board.post.after_delete` | action (미선언) | `SeoBoardCacheListener` | `onPostDelete` | 20 |
| `sirsoft-board.post.after_move` | action (미선언) | `BoardActivityLogListener` | `handlePostAfterMove` | 20 |
| `sirsoft-board.post.after_move` | action (미선언) | `BoardCommentsCountSyncListener` | `syncOnMove` | 10 |
| `sirsoft-board.post.after_move` | action (미선언) | `BoardNewSyncListener` | `followMove` | 10 |
| `sirsoft-board.post.after_move` | action (미선언) | `BoardPostsCountSyncListener` | `syncOnMove` | 10 |
| `sirsoft-board.post.after_move` | action (미선언) | `SeoBoardCacheListener` | `onPostMove` | 20 |
| `sirsoft-board.post.after_relocate` | action (미선언) | `SeoBoardCacheListener` | `onPostsRelocated` | 20 |
| `sirsoft-board.post.after_restore` | action (미선언) | `BoardActivityLogListener` | `handlePostAfterRestore` | 20 |
| `sirsoft-board.post.after_restore` | action (미선언) | `BoardCommentsCountSyncListener` | `syncCommentsCountForPost` | 10 |
| `sirsoft-board.post.after_restore` | action (미선언) | `BoardPostsCountSyncListener` | `syncPostsCount` | 10 |
| `sirsoft-board.post.after_restore` | action (미선언) | `PostReplySyncListener` | `syncRepliesCount` | 10 |
| `sirsoft-board.post.after_restore` | action (미선언) | `SeoBoardCacheListener` | `onPostUpdate` | 20 |
| `sirsoft-board.post.after_restore` | action (미선언) | `SeoBoardRegenerateListener` | `onPostChange` | 20 |
| `sirsoft-board.post.after_update` | action (미선언) | `BoardActivityLogListener` | `handlePostAfterUpdate` | 20 |
| `sirsoft-board.post.after_update` | action (미선언) | `SeoBoardCacheListener` | `onPostUpdate` | 20 |
| `sirsoft-board.post.after_update` | action (미선언) | `SeoBoardRegenerateListener` | `onPostChange` | 20 |
| `sirsoft-board.post.before_bulk_action` | action (미선언) | `SeoBoardCacheListener` | `onBulkActionStart` | 100 |
| `sirsoft-board.reaction.after_react` | action (미선언) | `BoardActivityLogListener` | `handleReactionAfterReact` | 20 |
| `sirsoft-board.report.after_blind_content` | action (미선언) | `BoardActivityLogListener` | `handleReportAfterBlindContent` | 20 |
| `sirsoft-board.report.after_bulk_update_status` | action (미선언) | `BoardActivityLogListener` | `handleReportAfterBulkUpdateStatus` | 20 |
| `sirsoft-board.report.after_cancel` | action (미선언) | `BoardActivityLogListener` | `handleReportAfterCancel` | 20 |
| `sirsoft-board.report.after_create` | action (미선언) | `BoardActivityLogListener` | `handleReportAfterCreate` | 20 |
| `sirsoft-board.report.after_delete` | action (미선언) | `BoardActivityLogListener` | `handleReportAfterDelete` | 20 |
| `sirsoft-board.report.after_delete_content` | action (미선언) | `BoardActivityLogListener` | `handleReportAfterDeleteContent` | 20 |
| `sirsoft-board.report.after_restore_content` | action (미선언) | `BoardActivityLogListener` | `handleReportAfterRestoreContent` | 20 |
| `sirsoft-board.report.after_update_status` | action (미선언) | `BoardActivityLogListener` | `handleReportAfterUpdateStatus` | 20 |
| `sirsoft-board.scrap.after_toggle` | action (미선언) | `BoardActivityLogListener` | `handleScrapAfterToggle` | 20 |
| `sirsoft-board.settings.after_bulk_apply` | action (미선언) | `BoardActivityLogListener` | `handleSettingsAfterBulkApply` | 20 |
| `sirsoft-board.settings.after_bulk_apply` | action (미선언) | `SeoBoardSettingsCacheListener` | `onBulkApply` | 20 |
| `sirsoft-board.settings.after_bulk_apply_aborted` | action (미선언) | `BoardActivityLogListener` | `handleSettingsAfterBulkApplyAborted` | 20 |
| `sirsoft-ckeditor5.image.filter_reference_sources` | filter | `Ckeditor5ReferenceSourcesListener` | `addBoardSources` | 10 |
| `sirsoft-ecommerce.inquiry.count_replies` | filter | `EcommerceInquiryHookListener` | `countReplies` | 10 |
| `sirsoft-ecommerce.inquiry.create` | filter | `EcommerceInquiryHookListener` | `createAndReturn` | 10 |
| `sirsoft-ecommerce.inquiry.delete` | filter | `EcommerceInquiryHookListener` | `deletePost` | 10 |
| `sirsoft-ecommerce.inquiry.delete_reply` | filter | `EcommerceInquiryHookListener` | `deleteReplyPost` | 10 |
| `sirsoft-ecommerce.inquiry.ensure_board` | filter | `EcommerceInquiryHookListener` | `ensureBoard` | 10 |
| `sirsoft-ecommerce.inquiry.get_by_ids` | filter | `EcommerceInquiryHookListener` | `getByIds` | 10 |
| `sirsoft-ecommerce.inquiry.get_settings` | filter | `EcommerceInquiryHookListener` | `getBoardSettings` | 10 |
| `sirsoft-ecommerce.inquiry.purge_sample_posts` | filter | `EcommerceInquiryHookListener` | `purgeSamplePosts` | 10 |
| `sirsoft-ecommerce.inquiry.seed_sample_post` | filter | `EcommerceInquiryHookListener` | `seedSamplePost` | 10 |
| `sirsoft-ecommerce.inquiry.sync_secret` | filter | `EcommerceInquiryHookListener` | `syncSecret` | 10 |
| `sirsoft-ecommerce.inquiry.update` | filter | `EcommerceInquiryHookListener` | `updatePost` | 10 |
| `sirsoft-ecommerce.inquiry.update_reply` | filter | `EcommerceInquiryHookListener` | `updateReplyPost` | 10 |
| `sirsoft-gdpr.necessary_storage.filter_provided_keys` | filter | `ProvideNecessaryStorageKeysListener` | `provide` | 10 |
<!-- @generated:hooks-subscribed END -->

<!-- @intent START -->
회원의 알림 수신 설정 4칸(`notify_post_complete`, `notify_post_reply`, `notify_comment`, `notify_reply_comment`)은
훅이 아니라 **회원 항목 선언**으로 코어 회원 폼에 들어갑니다. `module.php` 의 `getFields()` 가 회원 항목 집합
(`core.user`)에 예/아니오 항목 4개를 선언하고, 값은 `UserNotificationSetting` 모델(board 소유)에 그대로 두며
`Fields\UserNotificationFieldHandler` 가 읽고 씁니다. 검증 규칙, 저장, 화면 그리기는 코어 항목 엔진과 템플릿의
공용 조각이 맡으므로 가입, 관리자 추가, 관리자 수정, 내 정보 수정이 같은 규칙과 같은 저장 경로를 씁니다.
가입 화면 표시는 기본이 꺼짐이고 운영자가 환경설정 > 회원에서 켭니다. `core.user.*` 가운데 지금 구독하는 것은
`core.user.filter_resource_data` 하나로, 회원 응답의 최상위 키(`notify_*`)에 값을 싣습니다(회원 폼이 이 키로
초기값을 받습니다). 검증 규칙 필터나 저장 데이터 필터를 다시 구독하면 항목 엔진과 겹쳐 같은 칸을 두 번 검증하고
두 번 저장하므로 넣지 않습니다. `sirsoft-ckeditor5.image.filter_reference_sources` 구독은
board 글 본문(HTML 에디터)에 삽입된 이미지가 삭제 시 함께 정리되도록 참조 소스 목록에 게시글을
등록하는 자리입니다. `sirsoft-ecommerce.inquiry.*` 는 이커머스 "상품 문의"가 board 의
Post CRUD 를 재사용하는 위임 지점입니다 — 이커머스가 훅을 정의하고 board 가 답합니다. 운영 경로 9개
(`create`·`update`·`delete`·`update_reply`·`delete_reply`·`get_by_ids`·`get_settings`·`count_replies`·`sync_secret`)와
이커머스 샘플 시더 전용 2개(`seed_sample_post`·`purge_sample_posts`)입니다.

두 모듈은 서로를 의존성으로 선언하지 않으므로 **각자 자기 것만 씁니다.** board 가 훅에 답하다 실패하면
자기 문구(`sirsoft-board::messages.inquiry.*`)로 예외를 던지고, 이커머스는 그것을 자기 실패 응답으로
바꿉니다. 이커머스가 알아야 할 board 쪽 값(글 ID·글 모델 타입·게시판 설정·비밀글 열람 판정)은 전부 훅
반환값이나 인자로 건넵니다.

| 샘플 시더 훅 | 인자 | 반환 |
|---|---|---|
| `sirsoft-ecommerce.inquiry.seed_sample_post` | `(null, string $slug, array $question, ?array $reply)` — question: title·content·user_id·author_name·password(평문, board 가 해시)·is_secret·created_at / reply: content·user_id·created_at | `['post_id' => int, 'inquirable_type' => string]` · 게시판 없으면 이전 값 · 생성 뒤 게시판 글 수와 질문의 답변 수를 다시 센다 |
| `sirsoft-ecommerce.inquiry.purge_sample_posts` | `(0, string $slug, array<string, int[]> $inquirables)` — 타입별 글 ID 묶음 | 영구 삭제한 글 수 — 넘겨받은 자기 글 타입(Post) 글과 그 글의 답변만(같은 게시판 안). 그 글들의 댓글·첨부(저장소 파일 포함)·반응·스크랩도 지우고 게시판 글·댓글 수를 다시 센다. 운영자가 실제 문의에 단 답변은 남는다 |

`SeoBoardCacheListener` 가 `board.after_update`·`board.after_delete`·`board.posts.before_force_delete`
를 구독하는 것은 사이트맵 색인이 게시판(부모)과 게시글(자식)의 생명주기를 함께 따르게 하기
위해서입니다 — 게시판을 비활성화·삭제하면 게시글 URL 도 빠지고, 다시 활성화하면 공개 글만
1,000건 묶음(`SitemapIndexer::indexResources`)으로 재색인합니다. 글마다 색인하면 공개 글이 수만 건인
게시판에서 큐 작업 시간 제한을 넘겨 앞쪽 글만 색인된 채 실패합니다. 삭제 훅 둘은 삭제 트랜잭션과
원자적이도록 동기(sync) 실행입니다.

`SeoBoardCacheListener` 의 나머지 구독(글·댓글·게시판 수정)도 sync 입니다 — 캐시 무효화와 행 한 건의
색인은 저장한 요청 안에서 하고, 본문은 `DB::afterCommit` 으로 커밋 뒤에 비웁니다. 글 상세를 미리 다시
그리는 일과 게시판 활성 상태가 바뀔 때의 게시글 대량 재색인은 `SeoBoardRegenerateListener`(큐)가 맡습니다
— 무거운 일이 저장 응답을 늦추지 않게 하면서, 비우기가 큐로 밀려 워커가 돌 때까지 옛 화면이 보이는 일을 막습니다.

큐 드라이버가 `sync` 인 사이트에서는 큐 리스너도 저장한 요청 안에서 돕니다. 글 상세를 언어 수만큼 그리면 글마다
20초 남짓이 응답에 붙으므로, 그런 사이트에서는 미리 그리기를 건너뛰고 다음 봇 방문이 그립니다(글 이동·복사와 같음).
일괄 블라인드·복구·삭제(`post.before_bulk_action` ~ `post.after_bulk_action`) 사이에는 글마다의 색인만 맞추고
사이트맵 파일은 끝에 한 번 다시 씁니다.

비우는 범위는 그 게시판 화면으로 한정합니다. 게시판을 고치면 목록(`/board/{slug}`)과 쪽 변종(`/board/{slug}?*`),
글 상세(`/board/{slug}/*` — 상단 제목·이동 영역에 게시판 이름을 렌더)와 게시판 인덱스·홈·검색을 비우고, 글을 고치면
그 글 상세와 목록·쪽 변종을 비웁니다. 무효화 패턴의 와일드카드는 `*` 하나뿐이고 `?`·`.` 은 글자 그대로라,
다른 게시판(`/board/freedom` 등) 캐시는 남습니다.

회원의 이름, 닉네임, 표시 이름 종류가 바뀌면(`core.user.display_name_changed`) 그 회원의 글과 댓글이 어느 화면에
실렸는지 찾지 않고 게시판 화면 전체(`/board/*`, 게시판 인덱스)와 홈, 검색 화면을 비웁니다.

### 작성자 표시 이름 (1.3.0)

회원 이름을 응답에 실을 때는 `users.name` 을 직접 읽지 않고 `DisplayName\BoardDisplayNames` 를 거칩니다.

| 자리 | 영역 키 | 게시판별 설정 |
| --- | --- | --- |
| 사용자 화면(글, 댓글, 최근글, 인기글, 통합 검색, 스크랩과 반응 목록) | `sirsoft-board:posts` | 적용 (`boards.display_name_setting`) |
| 관리자 화면(게시글, 댓글, 신고, 스크랩, 반응 관리, 대시보드) | `sirsoft-board:admin` | 적용하지 않음 |
| 알림 본문의 글, 댓글 작성자 | `core:notification` | 적용하지 않음 |

- 이름 키(`author.name`, `author_name`, `member.name`)에는 그 화면의 표시 이름만 싣습니다. 실명은 관리자 화면 요청이고
  요청자에게 회원 조회 권한이 있으며 표시 이름과 다를 때만 `real_name`(평평한 키 옆에는 `author_real_name`)으로 싣습니다.
- 목록은 `BoardDisplayNames::preload()` 로 표시용 항목 값을 한 번에 읽습니다. 회원 관계를 컬럼 제한으로 읽을 때는
  `User::displayColumns()` 를 씁니다.
- 작성자 검색은 `applySearch()`(사용자 화면, 그 게시판에서 보이는 종류의 값만)와 `applyAdminSearch()`(이름과 닉네임)를,
  작성자순 정렬은 `sortExpression()` 을 씁니다. 정렬 식은 조인 없이 쓰는 상관 서브쿼리라 인덱스를 타지 못합니다.
- 최근글과 인기글처럼 캐시에 담기는 배열에는 이름을 굽지 않습니다. 회원 번호와 비회원 이름, 게시판 ID 를 `_author` 로
  담아 두고 `BoardService` 가 캐시에서 꺼낸 뒤 이름을 채웁니다.
- 신고 스냅샷과 조치 이력은 기록물입니다. 기록하는 시점의 관리자 화면 표시 이름을 남기고 그 뒤에는 고치지 않습니다.

### 비회원 작성자 항목 집합 (1.3.0)

비회원이 글과 댓글을 쓸 때 받는 항목은 항목 집합 `sirsoft-board.guest_author` 에 모입니다. 창구는 `Fields\GuestAuthorFields` 입니다.

| 무엇 | 값 |
| --- | --- |
| 요청 키 | `guest_fields.{항목 키}` |
| 표면 | 글 `guest_post`, 댓글 `guest_comment` |
| 값 저장 | 공용 항목 값 테이블. 소유자 종류는 글 `board_post`, 댓글 `board_comment` |
| 게시판별 설정 | `boards.guest_author_fields` — `{항목 키: {post: {enabled, required}, comment: {enabled, required}}}` |
| 받지 않는 유형 | 파일, 이미지 |

- 이름(`author_name`)과 비밀번호(`password`)는 글과 댓글의 컬럼에 저장하는 고정 항목이라 집합에 넣지 않습니다. 늘 사용, 늘 필수이며
  규칙을 더하려면 기존 검증 필터(`sirsoft-board.user_post.store_validation_rules`, `sirsoft-board.comment.store_validation_rules`)를 씁니다.
  두 필터는 집합의 규칙이 더해진 뒤에 종전과 같은 인자로 발화합니다.
- 다른 확장이 이 집합에 항목을 더하려면 `getFields()` 선언의 `field_set` 을 `sirsoft-board.guest_author` 로 적고 manifest 의
  `dependencies` 에 이 모듈을 적습니다. 항목은 게시판 설정의 「비회원 작성자 항목」 표에 출처와 함께 나타나고, 선언의 `locks` 로
  잠근 속성은 게시판에서 바꿀 수 없습니다. 요청 키와 값 저장은 위 표를 그대로 따릅니다(따로 만들지 않습니다).
- 게시판별 사용과 필수는 필터 `core.field.filter_definitions` 에서 항목 사본에 입힙니다. 저장된 항목 행의 사용, 필수는
  게시판이 정하지 않았을 때의 값입니다.
- 값은 비회원 정보 보유기간 처리(익명화와 삭제 둘 다)와 게시판 삭제 때 함께 파기됩니다.
- 추가 정보를 입력하지 않은 회원에게 열어 두는 쓰기 라우트는 `Listeners\ExemptRequiredFieldsRoutesListener::ROUTES` 한 곳에 있습니다.
  내용을 만들거나 바꾸는 라우트는 넣지 않습니다.

### 글 추가 항목 집합 (1.3.3)

게시판마다 집합 하나를 동적으로 등록합니다. 창구는 `Fields\PostFields`, 등록은 필터 `core.field.filter_sets` 구독자 `PostFieldSetListener` 입니다.

| 무엇 | 값 |
| --- | --- |
| 집합 이름 | `sirsoft-board.post_fields.{게시판 ID}` |
| 요청 키, 표면 | `post_fields.{항목 키}`, `post_write`(작성과 수정 공용) |
| 값 저장 | 공용 항목 값 테이블, 소유자 종류 `board_post` |
| 받는 유형 | `PostFields::ALLOWED_TYPES` 14종(주소 제외). 파일·이미지의 값은 게시판 첨부(`board_attachments`, 컬렉션 `post_field`, `field_key`)다 |

- 다른 확장의 항목 선언은 받지 않습니다. 집합이 게시판을 만들 때 생기므로 선언 대상이 될 수 없습니다. 글쓰기에 값을 더 받으려면 기존 글 검증 필터와 저장 훅을 씁니다.
- 글을 저장소에서 영구 삭제하는 경로를 새로 만들면 행을 지우기 전에 `PostFields::purgeMany()` 와 `GuestAuthorFields::purgeMany()` 를 부릅니다. 값 테이블은 글 번호로만 찾을 수 있습니다.
- 게시판 ID 목록은 요청마다 한 번만 읽습니다(집합 등록소는 요청 범위입니다).

### 게시판 복사 (1.3.3)

관리자 게시판 목록의 [복사]는 「설정만」과 「설정과 글 데이터」 중 하나로 새 게시판을 만듭니다. 창구는 `Services\BoardCopyService` 이고,
글 데이터는 큐 작업 `Jobs\CopyBoardPostsJob` 이 원글 묶음 50개씩 `PostRelocationService::copyForBoardClone()` 으로 옮깁니다.

| 훅 | 인자 | 언제 |
| --- | --- | --- |
| action `sirsoft-board.board.after_copy` | 원본 `Board`, 복사본 `Board`, 방식(`settings`·`with_posts`), 건수(`posts`·`comments`·`attachments`·`skipped`, 설정만이면 `[]`), 시작한 회원 ID(`?int`) | 설정만은 생성 직후, 글 포함은 마지막 청크 뒤 숫자 재계산·활성 복귀가 끝난 다음. 구독자마다 격리해 부른다 |
| action `sirsoft-board.board.copy_failed` | `BoardCopyJob`(`error_code`: `source_deleted`·`stalled`·`copy_error`·`queue_error`) | 실패로 닫고 복사본 게시판을 지운 뒤 |

- 게시판 복제 모드는 글 묶음마다 `post.before_copy_commit` 만 내고 `post.after_copy`·글별 「복사됨」 기록은 내지 않습니다 —
  개수 재계산·SEO·활동 로그는 작업 끝의 `board.after_copy` 한 번으로 갈음합니다. 글에 딸린 자료를 자기 테이블에 두는 확장은
  `before_copy_commit` 의 문맥(`post_id_map` 등)으로 복제합니다(트랜잭션 안이라 실패하면 그 묶음이 함께 되돌아갑니다).
- 새 글 알림·새글 모음·포인트는 생기지 않습니다(`post.after_create` 를 내지 않습니다).
- 이 모듈의 구독자: 활동 로그(`board.copy`·`board.copy_failed`), SEO(글 포함일 때 복사본 읽기 역할 변경과 같은 처리).

### 게시물 이동·복사 (1.3.3)

원글 하나와 답변글 전부가 한 묶음이고, 묶음마다 트랜잭션 하나입니다. 창구는 `Services\PostRelocationService` 입니다.
발화 순서는 요청당 `before_relocate` → (묶음마다 `filter_relocate_block_reason` → `before_*_commit` → 커밋 → `after_*`) → `after_relocate` 입니다.

| 훅 | 인자 | 언제 |
| --- | --- | --- |
| action `sirsoft-board.post.before_relocate` | 원 게시판 slug, 처리 종류(`move`·`copy`), 글 ID 목록, 대상 게시판 ID 목록 | 요청마다 한 번, 아무 글도 건드리기 전. 본인인증 정책이 여기서 막는다 |
| filter `sirsoft-board.post.filter_relocate_block_reason` | `null`, 원글 `Post`, 처리 종류, 원 게시판 `Board`, 대상 게시판 `Board` | 글마다. `['code' => 문자열, 'label' => 화면 문구]` 를 돌려주면 그 글만 `blocked` 로 건너뛴다. 사전 점검에서도 부르므로 **부작용이 없어야 한다** |
| action `sirsoft-board.post.before_move_commit` | 원글, 원 게시판, 대상 게시판, 문맥 | 트랜잭션 안. 예외를 던지면 그 묶음의 행과 파일이 함께 되돌아간다 |
| action `sirsoft-board.post.after_move` | 원글, 원 slug, 대상 slug, 문맥 | 커밋 뒤 |
| action `sirsoft-board.post.before_copy_commit` | 복사본 원글, 원본 원글, 원 게시판, 대상 게시판, 문맥 | 트랜잭션 안 |
| action `sirsoft-board.post.after_copy` | 복사본 원글, 원본 원글, 원 slug, 대상 slug, 문맥 | 커밋 뒤. `post.after_create` 는 나지 않는다(새 글 알림·새글 모음·포인트가 다시 생기지 않게) |
| action `sirsoft-board.post.after_relocate` | 원 slug, 처리 종류, 대상별 결과 목록 | 요청마다 한 번, 맨 끝. 사이트맵 재생성처럼 무거운 일은 여기서 한 번만 한다 |

문맥은 이동이 `post_ids`·`comment_ids`·`source_board_id`·`target_board_id`, 복사가 `post_id_map`·`comment_id_map`·`attachment_id_map`(원본 ID => 복사본 ID)·`source_board_id`·`target_board_id` 입니다.

글에 딸린 자료를 자기 테이블에 두는 확장은 두 훅을 구독합니다. `board_id` 를 저장하지 않고 글 ID 로만 연결하면 이동은 할 일이 없습니다.

```php
// 이동: 자기 테이블의 게시판 번호를 따라 옮긴다
public function followMove(Post $post, string $sourceSlug, string $targetSlug, array $context = []): void
{
    $this->polls->moveToBoardByPostIds($context['post_ids'], $context['target_board_id']);
}

// 복사: 원본 ID => 복사본 ID 로 행을 복제한다
public function duplicate(Post $copy, Post $source, string $sourceSlug, string $targetSlug, array $context = []): void
{
    foreach ($context['post_id_map'] as $sourceId => $copyId) {
        $this->polls->duplicateForPost($sourceId, $copyId);
    }
}
```

`after_move`·`after_copy`·`after_relocate` 는 커밋 뒤라 구독자마다 격리해 부릅니다 — 하나가 예외를 던져도 나머지는 돌고, 글은 처리된 것으로 알립니다. 실패하면 되돌려야 하는 일은 `before_*_commit` 에서 합니다.

「같은 게시판으로는 못 한다」는 요청 검증(`ValidatesPostRelocation`)의 규칙이고 서비스의 규칙이 아닙니다. 다른 기능이 `PostRelocationService::copy()` 를 직접 부를 때는 걸리지 않습니다.
<!-- @intent END -->

## 훅 리스너

<!-- @generated:listeners START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 리스너 | 구독 훅 | 등록 방식 | HookListenerInterface | 파일 |
|---|---|---|---|---|
| `ActivityLogDescriptionResolver` | 1개 | 명시 등록 | ✅ | `src/Listeners/ActivityLogDescriptionResolver.php` |
| `BoardActivityLogListener` | 38개 | 명시 등록 | ✅ | `src/Listeners/BoardActivityLogListener.php` |
| `BoardCommentsCountSyncListener` | 8개 | 명시 등록 | ✅ | `src/Listeners/BoardCommentsCountSyncListener.php` |
| `BoardFeedHeadLinkListener` | 2개 | 명시 등록 | ✅ | `src/Listeners/BoardFeedHeadLinkListener.php` |
| `BoardGroupLifecycleListener` | 8개 | 명시 등록 | ✅ | `src/Listeners/BoardGroupLifecycleListener.php` |
| `BoardGroupScopeListener` | 2개 | 명시 등록 | ✅ | `src/Listeners/BoardGroupScopeListener.php` |
| `BoardNewSyncListener` | 4개 | 명시 등록 | ✅ | `src/Listeners/BoardNewSyncListener.php` |
| `BoardNotificationChannelListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/BoardNotificationChannelListener.php` |
| `BoardNotificationDataListener` | 3개 | 명시 등록 | ✅ | `src/Listeners/BoardNotificationDataListener.php` |
| `BoardPostsCountSyncListener` | 6개 | 명시 등록 | ✅ | `src/Listeners/BoardPostsCountSyncListener.php` |
| `BoardScopeLedgerListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/BoardScopeLedgerListener.php` |
| `Ckeditor5ReferenceSourcesListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/Ckeditor5ReferenceSourcesListener.php` |
| `CommentReplySyncListener` | 3개 | 명시 등록 | ✅ | `src/Listeners/CommentReplySyncListener.php` |
| `EcommerceInquiryHookListener` | 12개 | 명시 등록 | ✅ | `src/Listeners/EcommerceInquiryHookListener.php` |
| `ExemptRequiredFieldsRoutesListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/ExemptRequiredFieldsRoutesListener.php` |
| `GuestAuthorFieldDefinitionListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/GuestAuthorFieldDefinitionListener.php` |
| `PostAttachmentCountSyncListener` | 3개 | 명시 등록 | ✅ | `src/Listeners/PostAttachmentCountSyncListener.php` |
| `PostCountSyncListener` | 3개 | 명시 등록 | ✅ | `src/Listeners/PostCountSyncListener.php` |
| `PostFieldSetListener` | 5개 | 명시 등록 | ✅ | `src/Listeners/PostFieldSetListener.php` |
| `PostReplySyncListener` | 3개 | 명시 등록 | ✅ | `src/Listeners/PostReplySyncListener.php` |
| `PrivacyRetentionHandlerListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/PrivacyRetentionHandlerListener.php` |
| `ProvideNecessaryStorageKeysListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/ProvideNecessaryStorageKeysListener.php` |
| `SearchPostsListener` | 3개 | 명시 등록 | ✅ | `src/Listeners/SearchPostsListener.php` |
| `SeoBoardCacheListener` | 29개 | 명시 등록 | ✅ | `src/Listeners/SeoBoardCacheListener.php` |
| `SeoBoardRegenerateListener` | 8개 | 명시 등록 | ✅ | `src/Listeners/SeoBoardRegenerateListener.php` |
| `SeoBoardSettingsCacheListener` | 3개 | 명시 등록 | ✅ | `src/Listeners/SeoBoardSettingsCacheListener.php` |
| `ThumbnailServingListener` | 2개 | 명시 등록 | ✅ | `src/Listeners/ThumbnailServingListener.php` |
| `UserDeleteCleanupListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/UserDeleteCleanupListener.php` |
| `UserNotificationSettingsListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/UserNotificationSettingsListener.php` |
| `UserReactionInfoListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/UserReactionInfoListener.php` |
| `UserScrapInfoListener` | 1개 | 명시 등록 | ✅ | `src/Listeners/UserScrapInfoListener.php` |
<!-- @generated:listeners END -->

<!-- @intent START -->
`BoardActivityLogListener` 하나가 30개 훅을 구독하는 것이 의도된 형태입니다 — 활동 로그는
"무엇이 언제 왜 바뀌었는가"를 도메인 전체에서 일관된 형식으로 남겨야 하므로, 도메인별로
리스너를 쪼개면 로그 스키마가 갈라질 위험이 커집니다. 반대로 카운트 동기화(`*CountSyncListener`)
는 목적이 하나씩이라 도메인별로 쪼개져 있습니다 — 첨부 개수와 댓글 개수는 서로 독립적으로
실패해도 되므로, 한쪽이 예외를 던져도 다른 쪽 동기화는 영향받지 않습니다.

`ThumbnailServingListener` 는 첨부 미리보기 경로와 첨부 원본 제공자(`AttachmentThumbnailSourceProvider`,
권한 원본)를 코어 썸네일 목록에 더합니다. 제공자 목록 필터는 집계·분류·미리 생성마다 불리므로, 제공자는
그때마다 새로 만들지 않고 컨테이너에 공유 바인딩으로 묶어 다시 씁니다.
<!-- @intent END -->

## 레이아웃 확장

<!-- @generated:layout-extensions START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 대상 | 설명 |
|---|---|
| `resources/extensions/admin-ecommerce-inquiry-settings.g7.html` | 다른 확장/템플릿 레이아웃에 주입되는 조각 — 확장점 `inquiry_board_setting` |
| `resources/extensions/admin-user-reactions-tab.g7.html` | 다른 확장/템플릿 레이아웃에 주입되는 조각 — 대상 레이아웃 `admin_user_detail` |
| `resources/extensions/admin-user-scraps-tab.g7.html` | 다른 확장/템플릿 레이아웃에 주입되는 조각 — 대상 레이아웃 `admin_user_detail` |
| `resources/extensions/admin-user-search-history-tab.g7.html` | 다른 확장/템플릿 레이아웃에 주입되는 조각 — 대상 레이아웃 `admin_user_detail` |
| `resources/extensions/admin_dashboard_community.g7.html` | 다른 확장/템플릿 레이아웃에 주입되는 조각 — 대상 레이아웃 `admin_dashboard` |
| `resources/extensions/admin_dashboard_quick_menu.g7.html` | 다른 확장/템플릿 레이아웃에 주입되는 조각 — 확장점 `admin_dashboard_quick_menu` |
<!-- @generated:layout-extensions END -->

<!-- @intent START -->
조각 중 `admin-ecommerce-inquiry-settings.g7.html`, `admin_dashboard_community.g7.html`,
`admin_dashboard_quick_menu.g7.html` 은 board 자신의 화면이 아니라 **다른 확장(이커머스 문의
설정 화면, 관리자 대시보드)에** 게시판 관련 UI 를 끼워 넣는 조각입니다. 이 모듈이 다른 확장의
레이아웃을 코드로 알지 못한 채(레이아웃 확장 시스템을 통해서만) UI 를 주입한다는 뜻입니다.
대시보드 커뮤니티 구획(`admin_dashboard_community.g7.html`)은 옛 확장 지점이 아니라 대시보드 레이아웃(`admin_dashboard`)에
overlay 로 붙습니다 — 구역 바로가기 탭 항목(`community`)은 `dashboard_tabs` 의 탭 목록에 `inject_props` 로 덧붙이고,
구역은 `dashboard_extension_tab_content` 에 자식으로 붙여 DOM id `dashboard_section_community` 를 줍니다(늘 보이고, 탭을 누르면
그 구역으로 스크롤). 탭 id 와 구역 id 가 짝이라 한쪽만 바꾸면 탭을 눌러도 갈 곳이 없습니다. 코어가 개요 구역에 남겨 둔
`admin_dashboard_community` 확장 지점은 탭을 모르는 예전 확장을 위한 자리로, 이 모듈은 더 쓰지 않습니다.
회원의 알림 수신 설정은 조각이 아니라 회원 항목 선언(`getFields()`)으로 들어갑니다. 관리자 회원 폼과 상세는
코어 템플릿의 공용 조각이 「확장 항목」 구획에 그리므로, 예전의 `user-notification-*` 조각 2개는 없앴습니다.

남의 화면에 붙는 조각은 그 화면의 권한만 있고 게시판 권한은 없는 운영자에게도 그려집니다. 예를 들어
쇼핑몰 환경설정은 쇼핑몰 설정 권한만으로 열리므로, 「문의 게시판」 조각의 게시판 목록(`board_list_for_inquiry`)은
게시판 조회 권한이 없는 운영자에게 403 이 됩니다. 그래서 이 데이터소스는 403 을 알림 없이 넘기고(`errorHandling`),
받기에 실패하면 `load_failed` 표시가 있는 빈 목록(`fallback`)을 둡니다. 칸은 그 표시를 보고 저장된 게시판을
보인 채 잠기며, 바꿀 수 없다는 안내를 냅니다 — 칸을 열어 두면 선택지가 안내(빈 값) 하나뿐이라 그것을 고르고
저장하는 순간 저장된 문의 게시판이 지워집니다. 남의 화면에 조각을 새로 붙일 때도 그 화면에 올 수 있는 역할이
게시판 API 권한을 갖는지 먼저 확인합니다.

이 모듈 관리자 화면의 첨부 업로더 — 관리자 글쓰기 첨부(`_attachments`)와 게시판 설정 반응 유형 아이콘 4곳(넓은 표의 행·새 행, 좁은 화면 카드의
행·새 행) — 은 코어 확장점 `attachment_uploader` 의 기본 업로더(default)다(7.2.0). 업로더 플러그인이 `mode="replace"` 로 바꿀 수 있다.
계약 `uploader` 의 `context.owner` 는 `sirsoft-board`, `purpose` 는 `admin_post_attachments`·`reaction_type_icon` 이다. 글쓰기 첨부는 저장 버튼의
`upload:board_attachments` 신호로 올리고(새 글은 정렬 주소 `null`), 업로드 권한이 없으면 계약의 `disabled` 가 참이다. 반응 아이콘은 고르는 즉시
올리고 정렬 API 가 없어 정렬 주소가 `null` 이다(끌어 정렬 표의 행 템플릿 안 확장점도 서버가 채운다). 사용자 글쓰기의 첨부 자리는 사용자 템플릿이
같은 확장점으로 연다. 계약과 규약은 코어 문서 `docs/extension/attachment-uploader.md`.
<!-- @intent END -->

### 사용자 화면 자리 (sirsoft-basic)

<!-- @intent START -->
이 모듈은 사용자 화면을 갖지 않습니다 — 방문자가 보는 게시판 화면은 사용자 템플릿(기준 구현 `sirsoft-basic`)이 그립니다.
그래서 확장이 게시판 사용자 화면에 표시나 입력칸을 붙이는 자리는 템플릿이 확장점으로 엽니다(7.1.1+). 같은 이름의 확장점은
모든 화면·모든 게시판 유형(basic·gallery·card)에 함께 있으므로, 확장은 이름으로 **한 번만** 등록하면 됩니다.

| 확장점 | 자리 | `context` 값 |
| --- | --- | --- |
| `board_post_row_badges` | 글이 보이는 모든 목록의 제목 바로 뒤 | `board_list` · `popular` · `home_recent` · `home_board_summary` · `user_posts` · `user_profile_recent` · `mypage_posts` · `mypage_scrap` · `search_all` · `search_posts` |
| `board_post_header_badges` | 글 상세 제목 바로 뒤 | `board_show` |
| `board_comment_row_badges` | 글 상세 댓글 머리 줄, 마이페이지 내 댓글 | `board_show_comment` · `mypage_comments` |
| `board_post_form_top` | 글쓰기 폼 맨 위(검증 오류 상자 아래) | — (`mode` 로 구분) |
| `board_post_form_bottom` | 글쓰기 폼 맨 아래(취소·저장 단추 위) | — (`mode` 로 구분) |

props 계약:

- 글 자리: `post`(행 원본) · `postId` · `boardSlug` · `context`. 상세 머리의 `post` 는 상세 응답의 `data` 다.
- 댓글 자리: `commentData`(행 원본) · `commentId` · `postId` · `boardSlug` · `context`.
- 글쓰기 자리: `mode`(`create`·`reply`·`edit`) · `boardSlug` · `postId`(새 글은 `null`) · `board`(글쓰기 틀 응답의 게시판).

글쓰기 자리에 끼운 입력칸이 이름(`name`)으로 값을 쓰면 글쓰기 폼 상태에 들어가 저장 요청(`POST`·`PUT …/posts`) 본문에 함께
실립니다. 이 모듈은 모르는 키를 저장하지 않고 무시하므로, 그 값을 저장하는 것은 확장이 게시글 저장 훅
(`sirsoft-board.post.after_create`·`after_update` 등, 위 「발행 훅」 표)으로 처리합니다. 목록·상세에 그 값을 실어 보내는 것도
조회 훅의 몫입니다. 자리마다의 놓는 곳·호스트 규칙은 코어 레이아웃 확장 문서의 「템플릿이 열어 두어야 하는 확장점」을 봅니다.
<!-- @intent END -->

## 공개 PHP 계약

1.3.0 부터 다른 확장은 이 모듈의 Model, Service, Repository, 테이블을 직접 쓰지 않고 매니페스트 `public_api` 가 공개하는
`Modules\Sirsoft\Board\Contracts` 네임스페이스만 쓴다. 계약은 서비스 컨테이너로 주입받고(`app(BoardDirectory::class)`), 메서드가
늘어도 계약 판(`VERSION`)은 그대로이며 구현은 이 모듈만 한다.

| 계약 | 하는 일 | 주요 메서드 |
|---|---|---|
| `Contracts\BoardDirectory` | 게시판 찾기와 이름, 주소(배너 위치 등에서 게시판을 고를 때) | `findBySlug`, `findById`, `findByIds`, `labelsBySlugs`, `search`(slug 와 다국어 이름 부분 일치) |

- 값은 읽기 전용 객체 `Contracts\Data\BoardSummary`(`id`, `slug`, `label` 현재 언어 이름, `url` 사이트 게시판 목록 경로)다.
  `fromModel()` 은 이 모듈 내부용이라 쓰지 않는다.
- 이 계약에 기대는 확장은 `dependencies`(또는 버전 제약형 `integrations`)에 `sirsoft-board: ">=1.3.0"` 을 적는다. 선택 연동이면
  계약이 바인딩됐는지(`app()->bound(BoardDirectory::class)`)도 함께 보고 기능을 켠다.

## 미들웨어

<!-- @generated:middleware START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 미들웨어 | 부착 대상(targets) | 우선순위 |
|---|---|---|
| `EnsureBoardExists` | `api.modules.sirsoft-board.boards.posts.*`, `api.modules.sirsoft-board.boards.comments.*`, `api.modules.sirsoft-board.boards.attachments.*`, `api.modules.sirsoft-board.boards.attachment.*`, `api.modules.sirsoft-board.boards.content-media.*`, `api.modules.sirsoft-board.admin.board.*` | - |
| `EnsureBoardActive` | `api.modules.sirsoft-board.boards.posts.store`, `api.modules.sirsoft-board.boards.posts.update`, `api.modules.sirsoft-board.boards.posts.destroy`, `api.modules.sirsoft-board.boards.posts.comments.store`, `api.modules.sirsoft-board.boards.posts.comments.update`, `api.modules.sirsoft-board.boards.posts.comments.destroy`, `api.modules.sirsoft-board.boards.comments.verify-password`, `api.modules.sirsoft-board.boards.posts.react`, `api.modules.sirsoft-board.boards.comments.react`, `api.modules.sirsoft-board.boards.posts.reports.store`, `api.modules.sirsoft-board.boards.comments.reports.store`, `api.modules.sirsoft-board.boards.posts.scrap.toggle`, `api.modules.sirsoft-board.boards.attachments.upload`, `api.modules.sirsoft-board.boards.attachments.reorder`, `api.modules.sirsoft-board.boards.attachments.destroy`, `api.modules.sirsoft-board.boards.content-media.upload`, `api.modules.sirsoft-board.boards.content-media.target` | - |
| `RewriteBoardReadDenial` | `api.modules.sirsoft-board.boards.posts.index`, `api.modules.sirsoft-board.boards.posts.show` | - |
| `EnsureBoardGroupAccess` | `api.modules.sirsoft-board.boards.show`, `api.modules.sirsoft-board.boards.posts.*`, `api.modules.sirsoft-board.boards.comments.*`, `api.modules.sirsoft-board.boards.attachments.*`, `api.modules.sirsoft-board.boards.attachment.download`, `api.modules.sirsoft-board.boards.content-media.*` | - |
| `EnsurePostWriteOrReply` | `api.modules.sirsoft-board.boards.posts.store`, `api.modules.sirsoft-board.boards.posts.update`, `api.modules.sirsoft-board.boards.posts.destroy`, `api.modules.sirsoft-board.boards.posts.verify-password-for-modify` | - |
| `EnsureBoardGroupActorAbility` | `api.modules.sirsoft-board.admin.board-groups.store`, `api.modules.sirsoft-board.admin.board-groups.update`, `api.modules.sirsoft-board.admin.board-groups.access`, `api.modules.sirsoft-board.admin.board-groups.admins`, `api.modules.sirsoft-board.admin.boards.update` | - |
<!-- @generated:middleware END -->

<!-- @intent START -->
`EnsureBoardActive` 는 사용하지 않는(비활성) 게시판의 사용자 쓰기 요청을 404 로 막습니다. 글·댓글·반응·신고·
스크랩뿐 아니라 첨부 올리기·순서·삭제(`attachments.*`)와 본문 미디어 올리기도 대상입니다. 관리자 라우트와 상품 문의
API(이커머스 모듈)는 대상이 아니므로 문의 게시판이 비활성이어도 문의 작성은 됩니다. 다만 상품 문의 창에서 게시판 첨부
주소를 직접 부르는 외부 템플릿은 그 게시판이 비활성이면 **첨부만 404** 가 됩니다(기본 템플릿의 문의 창은 이 주소를 쓰지
않습니다). 새 사용자 쓰기 라우트를 더하면 대상에 넣거나 `InactiveBoardWriteLedgerTest` 에 예외 사유를 적습니다.

그 밖의 요청 전처리(예: 게시판별 rate limit)가 필요해지면 이 자리에 선언형으로 추가하되, 대상(targets)을 명시해 자기 라우트에만 부착합니다.
<!-- @intent END -->

## 브로드캐스트 채널

<!-- @generated:channels START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
_등록하는 브로드캐스트 채널이 없습니다._
<!-- @generated:channels END -->

<!-- @intent START -->
실시간 갱신(새 댓글이 열려 있는 화면에 즉시 반영되는 등)은 이 모듈의 범위 밖입니다(§1 참고).
필요해지면 `sirsoft-board.{slug}.*` 채널을 신설하되, 게시판별로 채널을 분리해야 방문자가
관심 없는 다른 게시판의 이벤트까지 구독하지 않습니다.
<!-- @intent END -->

## 스케줄

<!-- @generated:schedules START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 스케줄 | 주기 | 설명 |
|---|---|---|
| `aggregate-stats` | `0 * * * *` | 게시물 현황 집계 |
| `prune-attachments` | `0 0 * * *` | 게시판 첨부 정리 |
| `new-prune` | `20 4 * * *` | 새글 모음 집계 정리 |
<!-- @generated:schedules END -->

<!-- @intent START -->
`prune-attachments` 는 두 가지 서로 다른 작업을 한 스케줄에 묶습니다 — "방치된 임시 첨부
정리"(업로드했지만 게시글 저장까지 이어지지 않은 파일)는 사용자 파일을 지우지 않으므로 항상
실행되고, "보존기간 경과 삭제 첨부 영구 정리"(이미 삭제 처리된 첨부의 실제 파일 파기)는
`attachment_settings.purge_enabled` 로 게이트됩니다 — module.php 에 실행 조건(`enabled_condition`)이 없는 것은
설정으로 스케줄 자체를 끄지 않는다는 뜻이고(운영자는 스케줄 관리의 사용 여부로 끈다), 실제 파기 여부만 설정으로 조정됩니다.
<!-- @intent END -->

## 알림 정의

<!-- @generated:notifications START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 알림 키 | 채널 |
|---|---|
| `new_comment` | `mail`, `database` |
| `reply_comment` | `mail`, `database` |
| `post_reply` | `mail`, `database` |
| `post_action` | `mail`, `database` |
| `new_post_admin` | `mail`, `database` |
| `report_received_admin` | `mail`, `database` |
| `report_action` | `mail`, `database` |
<!-- @generated:notifications END -->

**템플릿이 없는 수단(7.2.0)** 게시판 환경설정 알림 탭의 수단 하위 탭에서 그 수단 template 이 없는 정의에는 「템플릿 만들기」 스위치가 선다. 켜면 수단을 정의에 더해 저장하고 코어가 빈 template(꺼짐)을 만든다(코어 `docs/backend/notification-system.md` 「운영자가 켠 발송 수단의 빈 템플릿」). 안내 문구와 거절 시 되돌림(`board_notif_definitions_list` remount)은 코어 화면과 같다.

<!-- @intent START -->
7종 중 `new_comment`/`reply_comment`/`post_reply` 는 회원이 끌 수 있습니다
(`UserNotificationSetting`, 회원 항목 선언으로 회원 폼에 노출) — 반면 관리자 대상 알림
(`new_post_admin`/`report_received_admin`)과 신고 처리 결과 알림(`post_action`/`report_action`)
은 끌 수 없습니다. `post_action`과 `report_action`이 정확히 같은 훅 6개를 구독하는 것은
중복이 아니라 **관점의 차이**입니다 — 관리자가 직접 블라인드했는지, 신고 처리 결과로
블라인드됐는지에 따라 원 작성자에게 보이는 문구(원인 설명)가 갈라져야 하기 때문입니다.

관리자 대상 알림의 수신자(`related_users.board_managers`)는 그 게시판의 manager 역할
(`sirsoft-board.{slug}.manager`) 사용자이고, 아무도 없으면 최고관리자 1명으로 폴백합니다.
알림 데이터 리스너(`BoardNotificationDataListener`)는 이 조회를 모델 관계로 하지 않고
Repository 로만 합니다 — 역할 사용자는 `RoleRepositoryInterface::getUsersByIdentifier()`,
폴백은 `UserRepositoryInterface::findSuperAdmin()`, 신고 접수 알림의 "케이스당 1회" 판정과
최근 신고 로그는 `ReportRepositoryInterface::countLogsByReportSince()`·`findLatestLogByReport()`
입니다.
<!-- @intent END -->

## 활동 로그 훅

> 이 확장이 코어 활동 로그(`activity_logs`)에 기록을 남기기 위해 구독하는 훅 46개입니다.
> 코어 `docs/backend/activity-log-hooks.md` 에 있던 목록을 이 확장 소유로 옮긴 것입니다 —
> 확장이 훅을 더할 때 코어 문서를 고쳐야 하던 역방향 의존을 없애기 위해서입니다. 코어 문서에는
> 총계와 이 문서로의 링크만 남습니다.

> 새 항목을 추가하면 코어 `lang/{ko,en}/activity_log.php` 의 action 라벨과 description 본문,
> 그리고 번들 일본어 팩까지 함께 정의해야 합니다 — **모듈 lang 파일에 넣으면 해석되지
> 않습니다.**

### 게시판 모듈 훅 (BoardActivityLogListener)

**파일**: `modules/_bundled/sirsoft-board/src/Listeners/BoardActivityLogListener.php`
**총 38훅**

> 이 표에 `before_*` 훅이 없는 것은 누락이 아닙니다. 수정 전 스냅샷은 이 리스너가
> `before_*` 훅으로 직접 잡지 않고 **Service 가 잡아 `after_*` 훅의 인자로 넘깁니다**
> (`ChangeDetector::detect($model, $snapshot)`). `before_*` 훅 자체는 발행되며 그 목록은
> 위 「발행 훅」 절에 있습니다.

#### Board (10훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-board.board.after_create` | `handleBoardAfterCreate` | `board.create` | Admin | Board |
| `sirsoft-board.board.after_update` | `handleBoardAfterUpdate` | `board.update` | Admin | Board |
| `sirsoft-board.board.after_delete` | `handleBoardAfterDelete` | `board.delete` | Admin | Board |
| `sirsoft-board.board.after_add_to_menu` | `handleBoardAfterAddToMenu` | `board.add_to_menu` | Admin | Board |
| `sirsoft-board.board.after_remove_from_menu` | `handleBoardAfterRemoveFromMenu` | `board.remove_from_menu` | Admin | Board |
| `sirsoft-board.board.after_reorder` | `handleBoardAfterReorder` | `board.reorder` | Admin | - |
| `sirsoft-board.board.after_copy` | `handleBoardAfterCopy` | `board.copy` | Admin | Board |
| `sirsoft-board.board.copy_failed` | `handleBoardCopyFailed` | `board.copy_failed` | Admin | - |
| `sirsoft-board.settings.after_bulk_apply` | `handleSettingsAfterBulkApply` | `board_settings.bulk_apply` | Admin | - |
| `sirsoft-board.settings.after_bulk_apply_aborted` | `handleSettingsAfterBulkApplyAborted` | `board_settings.bulk_apply_aborted` | Admin | - |

#### BoardType (3훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-board.board_type.after_create` | `handleBoardTypeAfterCreate` | `board_type.create` | Admin | BoardType |
| `sirsoft-board.board_type.after_update` | `handleBoardTypeAfterUpdate` | `board_type.update` | Admin | BoardType |
| `sirsoft-board.board_type.after_delete` | `handleBoardTypeAfterDelete` | `board_type.delete` | Admin | BoardType |

#### Post (7훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-board.post.after_create` | `handlePostAfterCreate` | `post.create` | Admin | Post |
| `sirsoft-board.post.after_update` | `handlePostAfterUpdate` | `post.update` | Admin | Post |
| `sirsoft-board.post.after_delete` | `handlePostAfterDelete` | `post.delete` | Admin | Post |
| `sirsoft-board.post.after_blind` | `handlePostAfterBlind` | `post.blind` | Admin | Post |
| `sirsoft-board.post.after_restore` | `handlePostAfterRestore` | `post.restore` | Admin | Post |
| `sirsoft-board.post.after_move` | `handlePostAfterMove` | `post.move` | Admin | Post |
| `sirsoft-board.post.after_copy` | `handlePostAfterCopy` | `post.copy` | Admin | Post |

#### Comment (5훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-board.comment.after_create` | `handleCommentAfterCreate` | `comment.create` | Admin | Comment |
| `sirsoft-board.comment.after_update` | `handleCommentAfterUpdate` | `comment.update` | Admin | Comment |
| `sirsoft-board.comment.after_delete` | `handleCommentAfterDelete` | `comment.delete` | Admin | Comment |
| `sirsoft-board.comment.after_blind` | `handleCommentAfterBlind` | `comment.blind` | Admin | Comment |
| `sirsoft-board.comment.after_restore` | `handleCommentAfterRestore` | `comment.restore` | Admin | Comment |

#### Attachment (3훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-board.attachment.after_upload` | `handleAttachmentAfterUpload` | `attachment.upload` | Admin | Attachment |
| `sirsoft-board.attachment.after_delete` | `handleAttachmentAfterDelete` | `attachment.delete` | Admin | Attachment |
| `sirsoft-board.attachment.after_download` | `handleAttachmentAfterDownload` | `attachment.download` | Admin / User | Attachment |

#### Report (8훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-board.report.after_create` | `handleReportAfterCreate` | `report.create` | Admin | Report |
| `sirsoft-board.report.after_update_status` | `handleReportAfterUpdateStatus` | `report.update_status` | Admin | Report |
| `sirsoft-board.report.after_bulk_update_status` | `handleReportAfterBulkUpdateStatus` | `report.bulk_update_status` | Admin | - |
| `sirsoft-board.report.after_delete` | `handleReportAfterDelete` | `report.delete` | Admin | Report |
| `sirsoft-board.report.after_restore_content` | `handleReportAfterRestoreContent` | `report.restore_content` | Admin | Report |
| `sirsoft-board.report.after_blind_content` | `handleReportAfterBlindContent` | `report.blind_content` | Admin | Report |
| `sirsoft-board.report.after_delete_content` | `handleReportAfterDeleteContent` | `report.delete_content` | Admin | Report |
| `sirsoft-board.report.after_cancel` | `handleReportAfterCancel` | `report.cancel` | User | Report |

#### Scrap (1훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-board.scrap.after_toggle` | `handleScrapAfterToggle` | `scrap.scrap` / `scrap.unscrap` | User | Post |

#### Reaction (1훅)

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-board.reaction.after_react` | `handleReactionAfterReact` | `reaction.add` / `reaction.change` / `reaction.remove` (댓글이면 `comment_reaction.*`) | User | Post / Comment |

### 게시판 그룹 훅 (BoardGroupLifecycleListener)

**파일**: `modules/_bundled/sirsoft-board/src/Listeners/BoardGroupLifecycleListener.php`
**총 8훅**

| 훅 이름 | Listener 메서드 | Action (DB) | LogType | Loggable |
|---------|----------------|-------------|---------|----------|
| `sirsoft-board.group.after_create` | `handleGroupAfterCreate` | `board_group.create` | Admin | BoardGroup |
| `sirsoft-board.group.after_update` | `handleGroupAfterUpdate` | `board_group.update` | Admin | BoardGroup |
| `sirsoft-board.group.after_delete` | `handleGroupAfterDelete` | `board_group.delete` | Admin | BoardGroup |
| `sirsoft-board.group.after_access_change` | `handleGroupAfterAccessChange` | `board_group.access_change` | Admin | BoardGroup |
| `sirsoft-board.group.after_admins_change` | `handleGroupAfterAdminsChange` | `board_group.admins_change` | Admin | BoardGroup |
| `sirsoft-board.board.after_group_change` | `handleBoardAfterGroupChange` | `board.group_change` | Admin | Board |
| `core.user.before_delete` | `handleUserBeforeDelete` | - (기록 없음 — 그 회원의 접근 명단 행을 지운다) | - | - |
| `core.role.before_delete` | `handleRoleBeforeDelete` | - (기록 없음 — 그 역할의 접근 명단 행을 지운다) | - | - |
