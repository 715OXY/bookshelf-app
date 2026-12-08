# 読書計画・通知：採用仕様・検証記録

> 最新の文言・検証範囲は17節と[MS17最終化記録](ms17-finalization.md)を参照。1〜16節の数値・保留状態は当時の記録として保持する。

> 1〜12節はIssue #91の設計・検証・承認履歴を保持した記録であり、未実装・未検証等の記述も当時の状態を示す。
> 13節はIssue #92の実装・検証時点の記録として保持する。
> 14節はIssue #93の実装・採用仕様・検証結果・引継ぎ時点の記録として保持する。
> Issue #94の動的Seeder・Factory・統合検証と当時の引継ぎは15節、正式20時の補足・MS16最新結果は16節を参照する。

## 1. 対象と根拠

- 対象マイルストーン：MS15「★読書計画＋リマインダー通知」
- 対象Issue：[#91「仕様整理とDB・モデル基盤を整備する」](https://github.com/715OXY/bookshelf-app/issues/91)
- 記録・検証日：2026-12-03
- リポジトリ：715OXY/bookshelf-app
- 作業ブランチ：feature/issue-91-reading-plan-foundation
- 基準HEAD：d5538d47f978fd726120c148a675e51258fe4bfe（短縮形d5538d4）
- 検証対象：基準HEADに実装13ファイルの変更を加えた未コミット状態。基準HEADは今回の実装コミットではない。
- 開発標準：Laravel AI駆動開発標準 v1.0 — Lite、AGENTS.md v1.2
- 根拠：ユーザー承認済みのSTEP 2-A・3-A〜3-C・4・5-A・5-D-1作業指示、実Migration・Enum・Model・Cast・テスト、提供Blade・既存実装

2026-12-03のユーザー最終承認により、現行DB・モデル設計を採用仕様として確定した。
PMによる正式なテーブル仕様書承認とは区別し、PM回答待ちによるマージ・Issue Close保留は解除する。
検証時点の未コミット状態・暫定設計でのレビュー結果等は当時の履歴として保持し、最新の承認状態・進行方針は2-4節を参照する。
公式Excel原本は今回直接参照できておらず、PM回答は正式作業指示に記載された要約として受領した。
Excelの更新は停止中で、生成されたER図画像を実装の正本には使用しない。

実行検証の数値は、ユーザーがWSLで実行しChatGPTが確認した実測値として
STEP 5-A指示で共有された記録である。今回Codexが再実行・再計測した結果ではない。
DB構造とER図の記録は[DB設計](database-design.md)へ集約する。

## 2. 仕様根拠・承認状態

### 2-1. PM回答に基づく仕様の要約

| 根拠 | 仕様・後続実装条件 |
|---|---|
| H110 | 進行中・完了・期限切れの3状態 |
| H112 | 同一会員・同一書籍の進行中計画のみ重複禁止 |
| H114 | 期日変更・期限切れ計画の再開 |
| H115 | 進行中計画の読了、完了日時の記録 |
| H116 | 期日が日本時間の当日より前の進行中計画を自動失効。期日当日は対象外 |
| H120 | 日本時間20:00の日次処理 |
| H121 | 書籍削除時に関連計画を削除 |
| H122 | 計画削除後も既存通知履歴を保持 |
| H124 | 本人の計画一覧・状態絞り込み、期日昇順・同一期日のID降順 |

上記は業務仕様の要約であり、CRUD・バッチ・通知機能の実装済みを示すものではない。

### 2-2. ユーザー承認済み採用仕様

- reading_plansの10カラム、標準notificationsの8カラム。
- DATE期日、DATETIME業務日時、VIRTUAL生成列＋複合UNIQUE、状態CHECK、指定索引。
- user_idのRESTRICT、book_idのCASCADE、通知への書籍・計画FKなし。
- UTC保存・Asia/Tokyo属性取得、ReadingPlanStatus Enum、Model・関連・最小scope。

これらは2026-12-03のユーザー最終承認により採用仕様として確定した。PM正式承認済み仕様へ読み替えない。

### 2-3. PM未回答事項の継続管理

- H123：現行テーブル仕様はユーザー承認済み採用仕様。PM正式承認は未取得。
- H113／H114：完了計画の編集可否。
- H115と提供Blade：期限切れ計画の読了要求への応答。
- 日本時間表示・UTC保存方針の正式確認。
- バッチ未実行日・手動再実行・再通知条件。
- H127〜H130：既存実装方針案はすべてユーザー承認済み・PM未回答。追加ヒアリング候補の正式登録・PM回答取得済みとは扱わない。

上記はPMへの確認管理事項であり、ユーザー承認済みの既存方針案で実装を継続する。
PM回答取得後は出典・採用仕様との差分・影響を整理し、承認を経て必要な変更と再検証を行う。

### 2-4. ユーザー最終承認・進行方針（2026-12-03）

ユーザーがH123およびH127〜H130に関する既存実装方針案をすべて承認した。
現行DB・モデル設計を採用仕様とし、PM回答待ちを理由とする
[PR #96](https://github.com/715OXY/bookshelf-app/pull/96)のマージ・Issue #91のClose保留を解除する。
今回の承認による設計・実装内容の変更はない。PM回答・正式承認は取得済みと記録しない。

今後のBookshelfプロジェクトでは、次のユーザー承認方針を最優先とする。

1. 提出期限内にすべての要求機能を実装する。
2. 未確認仕様はヒアリング項目として管理しつつ、妥当な仕様を採用して実装を継続する。
3. 新規ヒアリングはテーブル仕様・API仕様・バリデーションメッセージ・テストケースを優先する。

後続Issueの未実装業務機能は引き続き未実装として扱う。
マージ・Issue Closeはユーザー管理下の別工程であり、本資料更新では実施しない。

## 3. 実装済み基盤と未実装範囲

### 3-1. ReadingPlanStatus

[ReadingPlanStatus](../app/Enums/ReadingPlanStatus.php)はstring Backed Enum。
cases()・value・Completed case・label()・badgeClass()が提供Bladeの接続契約となる。

| case | value | label() | badgeClass() |
|---|---|---|---|
| InProgress | in_progress | 進行中 | bg-blue-100 text-blue-600 |
| Completed | completed | 完了 | bg-green-100 text-green-700 |
| Expired | expired | 期限切れ | bg-red-100 text-red-700 |

DEFAULT・CHECK・Enumの値は一致する。バッジ6クラスは既存Bladeとビルド済みCSSに存在し、
提供Blade・CSS・Tailwind設定を変更していない。

### 3-2. Model・関連・scope

[ReadingPlan](../app/Models/ReadingPlan.php)はHasFactoryを使用し、テーブル名はreading_plans、
整数AUTO_INCREMENT主キーid、標準timestamps、初期状態in_progressを持つ。

| 項目 | 実装契約 |
|---|---|
| fillable | book_id、target_dateのみ |
| hidden | active_slot |
| casts | status → ReadingPlanStatus、target_date → date、completed_at・expired_at → UtcDateTimeInTokyo |
| user() | BelongsTo、PHPDocは`BelongsTo<User, ReadingPlan>` |
| book() | BelongsTo、PHPDocは`BelongsTo<Book, ReadingPlan>` |
| User::readingPlans() | HasMany、PHPDocは`HasMany<ReadingPlan>` |
| Book::readingPlans() | HasMany、PHPDocは`HasMany<ReadingPlan>` |
| inStatus(ReadingPlanStatus $status) | 状態の内部値で絞り込み |
| orderedByTargetDate() | target_date昇順、id降順 |
| dueForExpiration(CarbonInterface $today) | 引数を変更せずAsia/Tokyoの暦日を取得し、進行中かつtarget_dateが当日より前の行だけ抽出 |

各scopeはBuilderを受け取り返す。PHPDocは`Builder<ReadingPlan>`。
本人限定のグローバルscope、Modelイベント、状態更新・通知発行の副作用は追加しない。
[User](../app/Models/User.php)・[Book](../app/Models/Book.php)はreadingPlans()だけを追加し、
Userの既存Notifiableと既存関連を維持した。

fillableは一括代入を制限するもので、直接代入やQuery Builder更新を禁止する認可機構ではない。
所有者・操作権限は後続Policy等で保証し、user_idは認証会員から関連付ける。
active_slotはDB生成値として読み取りだけに使用する。

### 3-3. Laravel標準通知基盤

標準notifications MigrationとUserのNotifiableによる関連を利用する。
独自Notificationクラス・送信台帳・未読専用索引は今回追加していない。
テストでは標準DatabaseNotificationの保存・配列キャスト・未読既読関連を確認したが、
アプリの通知発行・HTTP一覧・既読化機能を実装済みとは扱わない。

### 3-4. 未実装の業務機能

CRUD、Policy、FormRequest、読了、期限切れ計画の再開、自動失効の状態更新、
通知発行、通知画面への接続・本人認可・既読化、Schedule、ReadingPlanSeederは未実装。
提供Blade自体は存在するが、上記業務機能の利用開始を意味しない。
ReadingPlanFactoryも今回追加していない。

## 4. 日時管理の採用仕様

- [config/app.php](../config/app.php)のアプリ全体UTC設定を維持する。
- target_dateは時刻・タイムゾーンを持たないDATEの暦日。表示はformat('Y-m-d')を利用し、期日判定の「当日」はAsia/Tokyoで明示する。
- completed_at・expired_atはUTCのDATETIME(0)として保存する。
- [UtcDateTimeInTokyo](../app/Casts/UtcDateTimeInTokyo.php)でUTC保存値を解釈し、属性取得時はAsia/TokyoのCarbonImmutableを返す。
- DateTimeInterfaceは元のオブジェクトを変更せずUTCへ変換する。文字列はUTCの厳密なY-m-d H:i:sだけを受け付け、不正形式・存在しない日付・自動補正を拒否する。
- UTC変換後の年1000〜9999を確認する。日時オブジェクトの小数秒は保存時に秒精度へ切り落とし、NULLは取得・保存ともNULLとする。
- withoutObjectCaching=trueにより代入オブジェクトを再利用せず、代入直後もUTC保存値から日本時間を返す。往復保存・再代入で時差を二重適用しない。
- created_at・updated_atおよび標準通知日時はLaravel標準TIMESTAMPのまま。業務日時の2040年テスト成功を、監査日時を含む全カラムの2038年制約解消とは扱わない。

Asia/Tokyoには歴史的なオフセットがあり、西暦1000年の下限変換ではLMTのUTC+09:18:59を用いる。
全時代で固定UTC+09:00として扱わない。
根拠は[tzdataのAsia/Tokyo定義](https://cr.openjdk.org/~naoto/tz2025b/webrev.00/src/java.base/share/data/tzdata/asia.html)を参照する。

### 属性取得と配列・JSON化の違い

属性取得したCarbonImmutableをBladeでformatすると日本時間になる。
一方、EloquentのtoArray()/toJson()では標準serializeDate経由でUTCのISO文字列になる。
例としてUTC保存値2030-06-01 15:30:00は、属性表示で2030-06-02 00:30:00、
標準JSONでは2030-06-01T15:30:00.000000Zとなる。これはvendor実装を静的確認した挙動で、
日時JSON値を直接固定する追加テストはS-01の改善候補である。

Query BuilderやEloquent Builderの一括UPDATE、upsert等は属性キャスト非適用経路となる。
後続処理ではUTCへ明示変換した値を書き込み、生成列を更新属性へ含めない。

## 5. DB制約の責務と削除

型・カラム・全索引名・制約名・ER図は[DB設計](database-design.md)を参照する。

- DBの生成列＋UNIQUEは進行中計画の重複を防ぎ、完了・期限切れ履歴の複数保持を許可する。
- 状態CHECKはEnumを経由しない書込みでも不正値を拒否する。
- FKは会員・書籍の参照整合性を保証し、書籍削除は全会員分の関連計画へCASCADEする。
- 通知は書籍・計画への物理FKを持たず、削除後もdataのスナップショットで表示する設計。
- 会員削除機能の新規追加は行わない。user_idのRESTRICTはDB基盤の参照制約である。

DB制約・fillableは認証認可、期日の入力検証、状態遷移の操作制限の代替ではない。
既存Web・APIの書籍削除はトランザクション内で実施し、計画削除はDBへ委ねる。
削除後の障害で書籍・計画が復元され、通知の全保存値を維持することをFeature Testで確認済み。

## 6. 状態遷移・通知処理の引継ぎ仕様

以下は仕様整理・後続実装予定であり、今回のModelやscopeが遷移処理を実行するものではない。

| 操作 | 遷移・条件 | 日時・競合条件 | 実装先 |
|---|---|---|---|
| 新規作成 | 進行中を初期状態とする | 日本時間の当日以降の期日、進行中重複を拒否 | #92 |
| 読了 | 進行中 → 完了 | completed_atへ実際の読了日時をUTCで記録 | #92 |
| 自動失効 | 進行中 → 期限切れ | target_dateが日本時間の当日より前。expired_atは実際の状態変更日時をUTCで記録 | #93 |
| 期限変更による再開 | 期限切れ → 進行中 | 当日以降の有効期日、進行中重複の確認、expired_atをNULLへ戻す | #92 |
| 所有者による削除 | 全状態 → 物理削除 | 既存通知を保持 | #92 |
| 完了計画の編集 | ユーザー承認済みの既存方針案を採用 | H113／H114のPM確認は継続管理し、回答待ちで実装を停止しない | #92 |
| 期限切れ計画の読了要求 | ユーザー承認済みの既存方針案を採用 | H115と提供Bladeの不整合は後続業務処理で扱い、既存の完了遷移条件を維持する。PM未回答 | #92 |

提供[計画一覧Blade](../resources/views/reading-plans/index.blade.php)はCompleted以外へ読了・編集操作を表示する。
表示条件を変更せず、後続の業務処理・エラー応答とPM確認で扱う。

### 通知時点ごとの対象状態

| timing | 日本時間の当日との関係 | 対象状態 |
|---|---|---|
| three_days_before | target_dateが当日の3日後 | 進行中 |
| on_due_date | target_dateが当日 | 進行中 |
| three_days_after | target_dateが当日の3日前 | 期限切れ、および当該バッチで期限切れとなる未完了計画 |

完了計画は全タイミングで通知対象外。「未完了」だけで全タイミングを一括抽出しない。
失効処理を先に行い、その後に通知候補を抽出することで、公式Seeder ID 3の
同一バッチ内の失効・3日後通知を成立させる。日本時間20:00の実行登録は#93で行う。
日次1回を前提とし、再実行時の重複防止は標準通知基盤で実現する最小構成を#93で検討する。
未実行日の追跡・再通知・期日変更後の再送条件は、ユーザー承認済みの既存方針案に従って#93で実装し、PM未回答事項として継続管理する。

### 通知dataの引継ぎ契約

これは後続Notificationクラスの設計であり、現時点のTEXT列にキー制約を設けたものではない。
提供[通知Blade](../resources/views/notifications/index.blade.php)はtiming・title・bodyを参照する。

| キー | データ型 | 必須性・用途 |
|---|---|---|
| timing | string | 接続契約上必須。上記3値のいずれか |
| title | string | 接続契約上必須。発行時の表示見出し |
| body | string | 接続契約上必須。発行時の通知本文 |
| reading_plan_id | integer | 追加推奨。追跡用スナップショット、物理FKなし |
| book_id | integer | 追加推奨。追跡用スナップショット、物理FKなし |
| book_title | string | 追加推奨。削除後も表示できる発行時書名 |
| target_date | string（Y-m-d） | 追加推奨。発行時点の暦日期日 |

削除済み書籍・計画の再取得を表示の必須条件としない。Laravel標準DatabaseChannelを使用する。

## 7. Migration適用・復旧条件

- 開発用DBへの新規Migration適用は保留中。testing内での成功を開発用DBの適用済みと混同しない。
- upは新規2テーブルだけを作成する。既存7テーブルの変更・既存データの更新は行わない。
- downは新規2テーブルとその全計画・通知データを削除する。親テーブル保持と新機能データ保持は異なる。
- MySQLのDDLには[暗黙コミット](https://dev.mysql.com/doc/refman/8.4/en/implicit-commit.html)がある。reading_plansのテーブル作成とCHECK追加は別DDLであり、Migration全体の自動ロールバックを前提としない。
- 途中失敗ではテーブル・索引・FK・CHECKの部分適用状態とMigration履歴を確認する。up完了前に履歴へ登録されない場合もある。
- 復旧前に対象DB、適用履歴、保持すべきデータ、利用可能なバックアップ、書込み停止・旧コードとの互換性を確認する。
- 再適用は空テーブルの再作成であり、削除済みデータの復元ではない。必要なデータは別途バックアップから復元する前提となる。
- 無条件のmigrate:freshやrollbackを復旧手順としない。実環境の操作はユーザーが対象・影響・承認を確認する別工程とする。

## 8. 実行検証記録（STEP 4）

検証日2026-12-03、対象ブランチ・基準HEAD・未コミット状態は1節のとおり。
以下は既取得のユーザー実行・ChatGPT確認記録を転記したもので、今回の資料更新後の再実行結果ではない。

| 検証 | 実測値・確認結果 |
|---|---|
| DB安全確認 | 開発用laravel／テスト用testingの分離確認済み。DatabaseConnectionTestは1 passed／6 assertions、終了コード0 |
| PHP構文 | 13／13ファイル成功。修正後の日時キャストテストを含む |
| Unit Test | 77ケース／178 assertions、Failure・Error 0、既知Deprecation 1、終了コード0 |
| Migration隔離 | 1ケース／438 assertions、終了コード0 |
| DB制約 | 30ケース／224 assertions、終了コード0 |
| 基盤Feature | 18ケース／182 assertions、終了コード0 |
| 追加テスト合計 | 126ケース／1,022 assertions、Failure・Error 0、既知Deprecation 1 |
| 全体回帰 | 1,104ケース／15,303 assertions、Failure・Error 0、Deprecation 1、終了コード0 |
| その他の全体回帰指標 | Warning・Risky・Skipped・Incomplete 0、57.620秒、76.50 MB |
| 新規Deprecation | 0 |
| Laravel Pint | 252ファイル／規約違反0、終了コード0 |
| Git Diff Check | 指摘なし |
| 最終コードレビュー | Critical・Major・Minor各0、Suggestion 2、必須修正なし |

追加テスト合計は77＋1＋30＋18＝126ケース、178＋438＋224＋182＝1,022 assertions。
全体回帰は追加126ケースを含むため、重複加算しない。
個別実行・回帰実行のDeprecationも合算しない。実行時間・メモリは単発の参考値である。

### 8-1. 実行環境・実ファイルで確認した版

| 区分 | バージョン・根拠 |
|---|---|
| PHP | 8.5.12（共有された実行結果） |
| PHPUnit | 10.5.66（共有実行結果とcomposer.lock） |
| MySQL | 8.4（共有された実行環境。今回パッチ番号を再確認していない） |
| Laravel | 10.50.4（composer.lock） |
| Laravel Sanctum | 3.3.3（composer.lock） |
| Laravel Pint | 1.30.4（composer.lock） |
| Carbon | 2.73.0（composer.lock） |

### 8-2. 対応テストと安全性

| ファイル | 主な検証責務 |
|---|---|
| [ReadingPlanStatusTest](../tests/Unit/Enums/ReadingPlanStatusTest.php) | 3状態、case名、内部値、表示、CSS、未定義値拒否 |
| [ReadingPlanTest](../tests/Unit/Models/ReadingPlanTest.php) | 属性・一括代入・hidden・Enum／日付／業務日時キャスト・関連定義 |
| [UtcDateTimeInTokyoTest](../tests/Unit/Casts/UtcDateTimeInTokyoTest.php) | UTC／日本時間境界、うるう日、格納範囲、非破壊変換、不正値、NULL、再代入 |
| [ReadingPlanMigrationTest](../tests/Feature/ReadingPlanMigrationTest.php) | 二組の隔離テーブル、定義・親データ保持、down・再適用、片付け・設定復元 |
| [ReadingPlanDatabaseConstraintsTest](../tests/Feature/ReadingPlanDatabaseConstraintsTest.php) | DEFAULT・NOT NULL・CHECK・生成列・UNIQUE・履歴・再開UPDATE・FK・CASCADE／RESTRICT |
| [ReadingPlanFoundationTest](../tests/Feature/ReadingPlanFoundationTest.php) | 関連・scope・DB往復、標準通知、計画削除時の通知保持、Web／API書籍削除・削除後障害時の復元 |

モデルUnit Testは既存ModelTestCaseのPDO接続禁止機構を利用する。
Feature Testは既存CreatesApplicationに加え、RefreshDatabase前にtesting環境・MySQL・
設定上のDB名・実効DB名を確認する。接続設定の秘密情報を出力しない。
Migration TestはRefreshDatabaseを使わず、トランザクション数0、testing実接続先、
ランダム接頭辞、対象不存在を確認してから隔離テーブルだけを操作し、通常テーブル・Migration履歴を変更しない。
日時固定・Dispatcher・Schema・既定接続・接続設定の復元を確認した。

### 8-3. 既知Deprecation

対象はLaravel Sanctum 3.3.3のvendor/laravel/sanctum/src/HasApiTokens.php:46、
HasApiTokens::createToken()の$expiresAt引数に関する暗黙的nullable宣言。
既存の許容事象との一致を再検証結果で確認済みとして共有された。
依存更新・vendor修正・警告を隠す設定変更は行っていない。

### 8-4. Failureと最小修正の履歴

初回Unit Testは75 passed・1 failed・1 deprecated、計77ケース、178 assertions、終了コード1。
下限データセットの1000-01-01 00:00:00 UTCに対し、期待09:00:00と実測09:18:59に差異があった。
実装とAsia/Tokyoの歴史的LMTを照合し、期待値を1000-01-01 09:18:59へ修正した。
実装本体は変更せず、下限ケース・固定期待値・テストケース数・アサーション数を維持し、根拠コメントを補足した。
修正後の構文確認・Unit再検証および全体回帰は上記のとおり成功した。

### 8-5. 未検証・保証範囲外

- 厳密な同時実行試験・並行HTTP実測、負荷試験、EXPLAINによる索引最適化は未実施。
- 開発用DBへのMigration適用、実rollback・バックアップ復元は未実施扱い。
- 後続CRUD・バッチ・通知・Schedule・Seeder・画面接続の統合／ブラウザ検証は未実施。
- PM正式承認は未取得。技術的品質検証の成功で代替しない。ユーザー最終承認により、PM回答待ちによるマージ・Issue Close保留は解除済み。

## 9. 最終コードレビュー（STEP 4-F-2）

実装13ファイルを直接レビューし、Critical 0・Major 0・Minor 0・Suggestion 2、必須修正なし。
STEP 4-F-2時点では承認済み暫定設計に対する技術的品質ゲートを合格と判断した。
当時の承認待ちからの変更は2-4節を参照する。PM正式承認と、ユーザー最終承認・GitHub上のマージ／Close処理は区別する。

| ID | 分類 | 改善候補・対応時期 |
|---|---|---|
| S-01 | Suggestion | 業務日時の配列・JSON化を独立した期待値で固定する。将来のAPI接続・日時出力仕様確定時に検討 |
| S-02 | Suggestion | Migration隔離テストで一組の片付け失敗後も、安全確認を満たす他の組の片付けを試行できる構造を検討。テスト安全性・AI開発標準の改善事項 |

両件ともIssue #91内での必須修正ではなく、コードは変更していない。
S-02の現行コードもSchema・既定接続・設定を内側のfinallyで復元する。
片付け自体の失敗時には隔離テーブルが残る可能性を、正常時の成功結果と区別する。

2026-12-03のSTEP 5-D-1指示で、ユーザーによるGitHub上のMermaid ER図の正常表示の目視確認結果を受領した。
Codexが今回ブラウザで再検証した結果ではなく、PHPUnitのケース数・Assertionsには加算しない。

## 10. 後続Issueへの引継ぎ

| Issue | 実装・確認する内容 |
|---|---|
| [#92](https://github.com/715OXY/bookshelf-app/issues/92) | 認証・所有者Policy、FormRequestと日本語エラー、CRUD・読了・再開、状態変更時の業務日時、UNIQUE違反の適切な入力エラー変換、提供Blade接続、完了計画の編集可否・期限切れ読了要求の仕様確認 |
| [#93](https://github.com/715OXY/bookshelf-app/issues/93) | 自動失効・expired_at記録、失効後のタイミング別通知、スナップショット、標準DatabaseChannel、本人限定通知一覧・既読化、日本時間20:00のSchedule、再実行・再通知・未実行日の仕様確認、一括UPDATE時のUTC明示 |
| [#94](https://github.com/715OXY/bookshelf-app/issues/94) | 公式指定6件の動的ReadingPlanSeeder、DatabaseSeeder統合、日本時間の基準日統一、ID 3の同一バッチ内失効・通知、統合・回帰・ブラウザ検証、採用仕様・実装・検証結果に基づく資料更新 |

通知ルート公開後は、共通ナビゲーションのunreadNotifications()->count()が有効になるため、
既存の書籍一覧・詳細等のSQL回帰を確認する。提供Bladeを変更せず、既存テストを弱体化しない。
Seederの日付生成もアプリ既定UTCのCarbon::today()任せにせず、日本時間の基準日と照合する。
後続機能は未実装のまま、ユーザー承認済みの既存方針案で実装を進める。PMへの確認管理と実装の進行を区別する。

## 11. AI-06試験運用・資料更新の管理

- 各工程でAGENTS.md正本・ブランチ・HEAD・作業範囲を確認した。
- 対象を段階ごとに限定し、SHA-256で先行成果物を保全した。
- ユーザーがDB分離・実効接続先を確認し、構文・Unit・隔離Migration・制約・Feature・全体回帰・Pintを段階実行した。
- Failure時は実コードとタイムゾーン仕様を確認し、期待値だけを最小修正して再検証した。
- 最終コードレビューで実装・テスト・規約を照合し、任意改善候補と必須修正を区別した。
- ChatGPTによる指示・結果レビュー、ユーザーによる方針承認・実行・工程管理、Codexによる実装・資料更新の役割を維持した。

以下はSTEP 5-A時点の履歴である。
STEP 5-Aは本資料の新設、DB設計の追記、READMEの実装状態・資料リンクの最小更新に限定する。
実装13ファイル・AGENTS.mdの保全確認結果は作業終了報告へ記録し、本資料のハッシュを自己参照で埋め込まない。
実DB照会、テスト・Pintの再実行、Excel更新、Commit・Push・PR作成は今回行わない。
現時点でAGENTS.mdの改訂は不要。AI-06試験運用全体の完了はSTEP 5のGit・PR工程後に別途評価する。
STEP 5-A時点ではIssue #91の正式完了、PM正式承認、次のGit工程を未完了としていた。
STEP 5-D-1ではユーザー最終承認を反映し、PM回答待ちによる完了保留を解除する。
今回の変更は指定Markdown3ファイルの承認状態・進行方針とユーザー目視確認結果の記録に限定し、Commit・Push・PR変更・マージ・Issue Closeは行わない。

## 12. 関連資料

- [README](../README.md)
- [DB設計・ER図](database-design.md)
- [MS11 Advanced Blade導入・引継ぎ記録](ms11-advanced-blade-handover.md)（当時の履歴）
- [マイ読書レポート設計・検証記録](reading-report.md)（先行マイルストーンの記録形式・履歴）
- [DB安全機構](../tests/CreatesApplication.php)・[モデルUnit基盤](../tests/Unit/Models/ModelTestCase.php)

## 13. Issue #92：読書計画CRUD・状態絞り込み・読了（2026-12-03）

### 13-1. 対象・根拠・承認状態

- 対象：[#92「読書計画CRUD」](https://github.com/715OXY/bookshelf-app/issues/92)、STEP 1-B〜3-A・3-B-1-R1・3-C-2〜4-A。
- ブランチ：feature/issue-92-reading-plan-crud。
- 基準HEAD：6d1533a16da362c7b278cadd90f1dc09b5ded09a。
- レビュー対象：上記HEADに実装・テスト11ファイルの未コミット変更を加えた状態。基準HEADは今回の実装コミットではない。
- 根拠：ユーザー承認済み正式作業指示、Issue #92の受入条件、実コード・テスト・提供Blade、ユーザーが共有した実行・ブラウザ検証結果。
- 開発標準：Laravel AI駆動開発標準 v1.0 — Lite、AGENTS.md v1.2。

以下はユーザー承認済みの採用仕様であり、PM正式回答・正式承認を取得した記録ではない。

| 確認事項 | 採用仕様・管理方針 |
|---|---|
| シート8-1 No.160〜162の条件・文言の不整合 | 文言は変更せず、13-4節の検証条件と日本語メッセージの対応を採用する。Excel原本の再照合・更新は今回行っていない |
| H113／H114：完了計画の編集 | 編集GET・更新PUTを403で拒否する |
| H115と提供Blade：期限切れ計画の読了 | 提供Bladeの読了ボタンを変更せず、バックエンドで403を返す |
| 日本時間・UTC | 期日判定はAsia/Tokyo、完了日時の保存はUTC、表示は既存キャストによる日本時間とする |

2026-12-03のユーザー承認方針に従い、PM未回答事項はヒアリング項目として管理し、開発停止条件としない。
回答を取得した場合は採用仕様との差分・影響を整理し、承認を経て必要な変更・再検証を行う。

### 13-2. 実装ファイル・7ルート・認可

| ファイル | 責務 |
|---|---|
| [ReadingPlanController](../app/Http/Controllers/ReadingPlanController.php) | 本人限定一覧、全書籍の選択、CRUD・読了、状態再確認・トランザクション・指定UNIQUE違反の変換 |
| [StoreReadingPlanRequest](../app/Http/Requests/StoreReadingPlanRequest.php) | 登録の認可・入力検証・日本語エラー・安全な旧入力 |
| [UpdateReadingPlanRequest](../app/Http/Requests/UpdateReadingPlanRequest.php) | 入力検証前の所有者・状態認可、期日検証、自身を除く重複確認 |
| [ReadingPlanPolicy](../app/Policies/ReadingPlanPolicy.php) | 所有者・状態別の操作制限 |
| [AuthServiceProvider](../app/Providers/AuthServiceProvider.php) | ReadingPlanとPolicyの対応登録 |
| [routes/web.php](../routes/web.php) | 既存auth:webグループへの7ルート追加 |

| HTTP | URI | ルート名 | 処理 |
|---|---|---|---|
| GET | /reading-plans | reading-plans.index | 本人の一覧・状態絞り込み |
| GET | /reading-plans/create | reading-plans.create | 作成フォーム |
| POST | /reading-plans | reading-plans.store | 登録 |
| GET | /reading-plans/{plan}/edit | reading-plans.edit | 編集フォーム |
| PUT | /reading-plans/{plan} | reading-plans.update | 期日変更・再開 |
| DELETE | /reading-plans/{plan} | reading-plans.destroy | 削除 |
| POST | /reading-plans/{plan}/complete | reading-plans.complete | 読了 |

全ルートはauth:web（Authenticate:web）の対象。未認証は既存ログイン処理に従い、
{plan}は暗黙のRoute Model Bindingで解決する。認証済みで対象が存在しなければ404、非所有者の操作は403となる。
一覧は認証会員のreadingPlans()から取得する。作成画面の書籍は登録者で制限せず、全書籍を選択可能とする。

| 所有者の計画状態 | 編集GET・更新PUT | 読了POST | 削除DELETE |
|---|---|---|---|
| 進行中 | 許可 | 許可（自動失効前なら期日超過後も可能） | 許可 |
| 完了 | 403 | 403 | 許可 |
| 期限切れ | 許可 | 403 | 許可 |

非所有者は上記すべての操作を403で拒否する。更新FormRequestは入力検証より先に認可し、
不正な入力を送っても認可エラーを入力エラーへ置き換えない。

### 13-3. 画面接続・状態遷移

- PG15一覧へ$readingPlans・$currentStatusを渡す。bookをEager Loadingし、target_date昇順・同一期日のid降順で取得する。
- statusが3状態の内部値なら絞り込み、それ以外の値・配列等の型は「すべて」へ戻す。$currentStatusは内部値または空文字列とし、提供Bladeの厳密比較に合わせる。
- PG16作成へid・title・authorの$books、PG17編集へbook取得済みの$readingPlanを渡す。ページネーション・検索は追加しない。
- 提供Blade・CSS・Tailwind、既存Model・Migrationは変更していない。期限切れ計画の読了ボタンは表示されたままで、要求時に403となる。

| 操作 | 状態・日時 | 保存する入力 |
|---|---|---|
| 登録 | 進行中。completed_at・expired_atはNULL | book_id・target_dateのみ。user_idは認証会員の関連から設定 |
| 進行中の期日変更 | 進行中を維持 | target_dateのみ |
| 期限切れの期日変更 | 進行中へ再開し、expired_atをNULLへ戻す | 当日以降のtarget_dateのみ。別の進行中計画と重複すれば拒否 |
| 読了 | 進行中→完了。completed_atに実際の操作日時をUTC保存 | リクエストの状態・日時は使用しない |
| 削除 | 所有者の全状態を物理削除。既存通知履歴を保持 | リクエストの属性書換えは行わない |

所有者・書籍・状態・完了日時・失効日時・生成列・監査日時の不正な書換えを受け付けない。
成功後はすべてreading-plans.indexへリダイレクトし、session('success')へ以下を設定する。

| 操作 | 成功メッセージ |
|---|---|
| 登録 | 読書計画を登録しました。 |
| 更新 | 読書計画を更新しました。 |
| 読了 | 読書計画を完了しました。 |
| 削除 | 読書計画を削除しました。 |

読了取消・レビュー投稿による自動読了、自動失効・通知発行・既読化は今回追加していない。

### 13-4. FormRequest・日本語メッセージ・旧入力

| 入力・対象 | 検証条件 | メッセージ |
|---|---|---|
| book_id・登録 | required | 書籍は必須です。 |
| book_id・登録 | integer（配列・真偽値・浮動小数点数等も拒否） | 書籍は整数で指定してください。 |
| book_id・登録 | exists:books,id | 選択された書籍が存在しません。 |
| book_id・登録 | 本人・同一書籍の進行中計画との重複 | この書籍には既に進行中の読書計画があります。 |
| target_date・登録／更新 | required | 期日は必須です。 |
| target_date・登録／更新 | date_format:Y-m-d | 期日は有効な日付を入力してください。 |
| target_date・登録／更新 | 日本時間の当日以降 | 期日は今日以降の日付を指定してください。 |
| target_date・更新 | 自身を除く本人・同一書籍の進行中計画との重複 | この書籍には既に進行中の読書計画があるため、期日を変更できません。 |

book_idは整数・文字列の型を確認してからinteger・existsへ進む。各項目のbailにより、
不正な型・形式の後に不要なDB照会や日付解析を続けない。重複照会は通常の検証エラーがない場合だけ行う。
更新時の書籍IDは保存済み計画から取得し、自身のIDは重複対象から除外する。
完了・期限切れ履歴や他会員の計画は重複対象としない。業務上の期日上限は追加しない。

期日はDATEの暦日として扱い、CarbonImmutable::now('Asia/Tokyo')で「当日」を確定する。
アプリ全体のUTC設定は維持する。読了はCarbonImmutable::now('UTC')を既存UtcDateTimeInTokyoへ渡し、
UTCで保存して属性取得時は日本時間を返す。UTC 2026-12-03 15:30:45→表示2026-12-04 00:30:45もテスト対象とする。

入力エラーは登録・編集の対象フォームへ戻す。HTMLフォーム用旧入力は検証対象キーだけを取り出し、
文字列・整数は文字列へ、それ以外の配列・真偽値・浮動小数点数・NULL等は空文字列へ変換する。
これにより旧入力由来の不正な型を提供Bladeへ渡さず、表示可能な入力値を保持する。JSON要求は既存FormRequestの処理に従う。

### 13-5. 重複制御・トランザクション・通知履歴

登録・更新時は事前の重複照会に加え、既存の生成列＋reading_plans_active_uniqueを最終防御とする。
SQLSTATE 23000・MySQLエラー1062・指定索引名の一致をすべて確認した場合だけ、
登録はbook_id、更新はtarget_dateの上記日本語バリデーションエラーへ変換する。
別索引・名前の類似する索引・他のエラー番号やSQLSTATEは再throwし、既存例外処理へ渡す。

登録・更新・読了・削除はDB::transactionで囲む。
更新・読了・削除はトランザクション内で対象行をlockForUpdateして再取得し、保存時点の状態で再認可する。
例外時は部分的な保存・削除を残さず、成功メッセージも設定しない。
計画削除処理はnotificationsへ削除を行わず、通知履歴の全保存値と書籍・他計画を維持する。
専用送信台帳・汎用サービス層等は追加していない。

### 13-6. 自動検証の実測結果・初回失敗の修正履歴

以下はユーザーが実行し、STEP 3-C-2〜4-A作業指示で共有した検証記録である。
今回の最終レビュー・資料更新でCodexが再実行・再計測した結果ではない。

| 検証 | 実測値・結果 |
|---|---|
| PHP構文 | 対象11ファイル、全成功 |
| DB安全確認 | 開発用laravel／テスト専用testingを分離。DatabaseConnectionTest 1件／6 assertions、PASS |
| [ReadingPlanAuthorizationTest](../tests/Feature/ReadingPlanAuthorizationTest.php) | 27／27成功。全ルートの未認証、非所有者、対象不存在、状態別拒否 |
| [ReadingPlanCrudTest](../tests/Feature/ReadingPlanCrudTest.php) | 27／27成功。一覧・絞り込み・フォーム・CRUD・再開・UTC日時・通知保持・N+1防止 |
| [ReadingPlanValidationTest](../tests/Feature/ReadingPlanValidationTest.php) | 51／51成功。指定メッセージ、不正な型・日付、必須・重複、旧入力、DB不変、日本時間境界 |
| [ReadingPlanWriteIntegrityTest](../tests/Feature/ReadingPlanWriteIntegrityTest.php) | 16／16成功。事前確認後のUNIQUE違反、他DB例外、書込後障害のrollback、ルート解決後の状態変化 |
| Issue #92追加Feature合計 | 121件成功／1,226 assertions、7.55秒、Failure・Error 0 |
| 全体回帰 | 1,225件（正常成功1,224・既知Sanctum Deprecation 1）／16,554 assertions、62.17秒、Failure・Error 0 |
| Issue #91比の全体回帰増分 | テスト数＋121件、Assertions＋1,251件 |
| Laravel Pint | 261ファイル、規約違反0、PASS |
| ルーティング | 指定7ルート登録済み、すべてAuthenticate:web適用、PASS |
| Git Diff Check（実行検証時） | 指摘なし、終了コード0 |

追加Featureは27＋27＋51＋16＝121ケース。全体回帰に含まれるため重複加算しない。
個別Featureの1,226 assertionsと全体回帰の増分1,251 assertionsは別実行の実測値として記録し、単純合算しない。
実行時間は単発の参考値。既知Sanctum Deprecationは8-3節の管理対象であり、警告を隠す設定変更や依存更新は行っていない。

[ReadingPlanHttpTestCase](../tests/Feature/ReadingPlanHttpTestCase.php)は既存CreatesApplicationの安全機構を維持し、
RefreshDatabaseより前にtesting環境・MySQL・設定DB名・実効DB名を確認する。
固定日時・一時的なイベントDispatcher・クエリログは終了時に復元・解除する。
競合テストはイベントを利用した再現と実UNIQUE制約の検証であり、並行HTTP実測・負荷試験を実施したものではない。

初回の追加Feature実行は121件中87成功・34失敗、1,226 assertions、終了コード1だった。
ReadingPlanValidationTestの書籍12ケース・期日22ケースで、フォーム再表示GETの後に旧入力の型を確認し、
フラッシュセッションの旧入力が破棄された後のNULLを文字列と比較していた。
同ファイルだけを修正し、GETより前に旧入力を検証し、明示した固定期待値とのassertSameで値・型を厳密比較する構成へ変更した。
日本語メッセージ・DB不変性・フォーム再表示・不正な型への対応を保持し、テストケースの削除・スキップ・弱体化は行っていない。
実装コードの変更はなく、修正後の全121件成功および上記全体回帰・Pintの結果を受領した。

### 13-7. ブラウザ検証（ユーザー実測・ChatGPT確認報告）

2026-12-03にチェックリスト14／14項目PASS、スクリーンショット15枚、ChatGPTによる画面・通信結果の確認済みとして共有された。
スクリーンショット自体はCodexに未提供であり、今回Codexが画像・ブラウザを直接確認した結果ではない。

- PG15：一覧・空一覧・ナビゲーション、すべて／進行中／完了／期限切れの絞り込み。
- PG16：作成画面、必須入力エラー、正常登録、進行中重複の拒否、入力エラー時の入力保持。
- PG17：編集画面、既存期日表示、期日変更。
- 読了と完了日表示、完了時の編集・読了ボタン非表示。
- 削除確認ダイアログ・正常削除、登録・更新・読了・削除の成功メッセージ。

| 実測項目 | 結果 |
|---|---|
| 書籍 | 7つの習慣 |
| 登録期日→更新期日 | 2026-12-03→2026-12-04 |
| 完了日 | 2026-12-03 |
| 一覧・フォーム表示 | HTTP 200 |
| 書込操作・入力エラー | HTTP 302→200 |
| 確認用計画 | 削除済み |

期限切れの絞り込みは該当0件での確認に限る。
期限切れ実データの表示・再開、非所有者の操作拒否のブラウザ確認は#94へ引き継ぐ。
これらのバックエンド動作は上記Feature Testの検証対象であり、ブラウザ未確認と区別する。

### 13-8. 最終レビュー・保全・Commit前準備

指定11ファイルを直接確認し、Issue #92の受入条件・提供Blade接続・認証認可・状態遷移・日本語検証・
日時・重複制御・トランザクション・例外処理・通知保持・テスト妥当性を照合した。
Critical 0・Major 0・Minor 0・Suggestion 0、必須修正事項なし。
既存11ファイルの変更前後SHA-256を照合し、本工程で実装・テストコードは変更していない。
AGENTS.md・提供Blade・Model／Enum／Cast・Migration・DB安全機構・DB設計資料も保持する。
資料更新はREADME.md・本資料だけとし、静的確認・差分確認の結果は作業終了報告に記録する。
テスト・Pint・DB操作、Commit・Push・PR作成・ブランチ操作は行わない。

### 13-9. 未確認仕様・後続Issueへの引継ぎ

| 対象 | 残作業・継続管理 |
|---|---|
| PM未回答 | シート8-1 No.160〜162、完了計画の編集、期限切れ計画の読了、日時方針等はユーザー承認済み採用仕様と区別して管理。PM回答取得済みとは扱わず、開発停止条件にしない |
| [#93](https://github.com/715OXY/bookshelf-app/issues/93) | 通知・リマインダー、自動失効とexpired_at記録、日本時間20:00の日次処理、通知一覧・既読化、削除後も表示可能なスナップショット、未実行日・再実行・再通知の条件。6節の対象状態・順序・data契約を引き継ぐ。現時点で未実装 |
| [#94](https://github.com/715OXY/bookshelf-app/issues/94) | 動的ReadingPlanSeeder・DatabaseSeeder統合、公式ID 3の同一バッチ内失効・通知、MS15統合検証、期限切れ実データの表示・再開と非所有者操作拒否のブラウザ確認。Seeder・当該統合検証は未実施 |
| 検証の限界 | 並行HTTP実測・負荷試験・EXPLAINは未実施。今回の資料更新後にPHPUnit・Pint・ブラウザ検証を再実行していない |
| Git工程 | Commit・Push・PR・マージ・Issue Closeはユーザー管理下の別工程 |

Issue #91のDB・モデル設計と検証履歴は変更しない。
上記未確認事項・後続実装を明示したうえで、Issue #92のCommit前準備を完了とする。

## 14. Issue #93：通知一覧・既読化・日次リマインダー（2026-12-03）

### 14-1. 対象・根拠・承認状態

- 対象：[#93「リマインダーのDB通知・既読化・日次バッチを実装する」](https://github.com/715OXY/bookshelf-app/issues/93)。
- ブランチ：feature/issue-93-reading-plan-reminders。
- 基準HEAD：d7a5b82456176c445dd7b221967d41e274c4d8ae。
- 対象状態：基準HEADに実装6ファイル・テスト3ファイルの未コミット変更を加えた状態。基準HEADは今回の実装コミットではない。
- 根拠：ユーザー承認済みSTEP 1-B〜3-A・補足指示・3-B-1-R1・3-C-2〜4-A、Issueの受入条件、実コード・提供Blade、共有された実測結果。
- 開発標準：Laravel AI駆動開発標準 v1.0 — Lite、AGENTS.md v1.2。

以下のPM回答は正式作業指示で共有された内容であり、今回Excel原本を直接再照合したものではない。

| 区分 | 根拠・採用内容 |
|---|---|
| 公式要件・共有されたPM回答 | Schedule＋Console Command、Notification facade＋標準DatabaseChannel。H116の自動失効、H117の状態別3timing、H120の日本時間20:00、通知履歴保持を適用 |
| H118の回答原文 | 「シーディング要件通りです。」。公式Seeder ID 3相当の同一バッチ内失効・3日後通知はシーディング要件に基づく |
| ユーザー承認済み採用方針 | 失効フェーズを先に確定して通知対象を抽出する処理順序。アプリ全体UTC・日本時間の基準日。未実行日の通知追送なし・未処理失効は次回処理 |
| H119 | PM回答は「1日1回前提」。通知先・計画・期日・timingによる詳細な重複防止、既読後や期日変更後の再通知条件全体をPM正式承認済みとは扱わない |
| 今回の具体化判断 | 下記クラス名・コマンド名・日本語文言、一覧の同時刻ID降順、再既読化も成功として最初のread_atを維持、計画ごとのトランザクション |
| PM未回答事項 | H123・H127〜H130等はユーザー承認済み採用仕様とPM正式回答を区別して継続管理。未回答を開発停止条件にしない |

20261129版Excel原本のシート12未反映という共有情報と、ユーザー側の作業用テーブル仕様書の更新履歴は別に扱う。
今回Excel・作業用テーブル仕様書・DB設計資料は更新せず、PM回答・正式承認の取得済みとは記載しない。

### 14-2. 実装ファイル・ルート・本人認可

| ファイル | 責務 |
|---|---|
| [SendReadingPlanReminders](../app/Console/Commands/SendReadingPlanReminders.php) | reading-plans:send-reminders。開始時の日本時間の基準日を一度確定し、Serviceを呼び出す |
| [Console Kernel](../app/Console/Kernel.php) | dailyAt('20:00')・timezone('Asia/Tokyo')・withoutOverlapping()で日次登録 |
| [NotificationController](../app/Http/Controllers/NotificationController.php) | 本人一覧・通知所有者確認・既読化・成功遷移 |
| [ReadingPlanReminder](../app/Notifications/ReadingPlanReminder.php) | databaseチャネルだけへ同期保存する7項目の通知。ShouldQueueは実装しない |
| [ReadingPlanReminderService](../app/Services/ReadingPlanReminderService.php) | 自動失効、状態別通知判定、行ロック後の再確認、送信済み確認と通知保存 |
| [routes/web.php](../routes/web.php) | 既存auth:webグループへ通知2ルートを追加。読書計画7ルートも維持 |

| HTTP | URI | ルート名 | 認証・動作 |
|---|---|---|---|
| GET | /notifications | notifications.index | 本人のnotifications()だけをcreated_at降順・同時刻id降順で取得。既読・未読の両方を表示し、自動既読化しない |
| POST | /notifications/{id}/read | notifications.read | 通知を行ロック付きで取得し、notifiable_typeとnotifiable_idの両方を認証会員と照合 |

全9ルートはauth:web。未認証は既存ログイン処理、他人・異なるmorph typeの通知操作は403、不存在は404となる。
既読化はリクエストから通知内容・通知先・read_atを取り込まず、ロック後に標準markAsRead()を呼ぶ。
再要求は成功として扱い、最初のread_at・通知内容を上書きしない。
成功後はnotifications.indexへ戻り、successに「通知を既読にしました。」を設定する。保存障害時はロールバックし、成功フラッシュを付けない。

提供[通知Blade](../resources/views/notifications/index.blade.php)へ$notificationsを渡し、保存済みdataだけで表示・既読化する。
計画・書籍を再取得したり、そのリンクを生成したりすることを表示の必須条件にしない。
書名・本文はBladeのエスケープ表示を利用し、HTMLとして扱わない。
未読件数は提供[ナビゲーション](../resources/views/layouts/navigation.blade.php)の既存取得を使用する。
PC・モバイルで同じ本人件数を表示し、不要なView Composerや独自件数保存を追加しない。

### 14-3. 通知data・文言・スナップショット

| キー | 型 | 内容 |
|---|---|---|
| timing | string | three_days_before / on_due_date / three_days_after |
| title | string | 下記の日本語見出し |
| body | string | 発行時の書名・期日を含む日本語本文 |
| reading_plan_id | integer | 発行元計画IDのスナップショット |
| book_id | integer | 発行元書籍IDのスナップショット |
| book_title | string | 保存時点の書名 |
| target_date | string（Y-m-d） | 保存時点の期日 |

| timing | title |
|---|---|
| three_days_before | 読書計画の期日まであと3日です |
| on_due_date | 読書計画の期日当日です |
| three_days_after | 読書計画の期日から3日が経過しました |

本文は「『書名』の読書計画の期日はYYYY-MM-DDです。」とする。
3日後通知には「読書計画の見直しをご検討ください。」を続ける。これらの文言は今回の設計文言であり、PM指定文言と混同しない。
標準UUID・通知クラス名・morph通知先・dataをDatabaseChannelで保存する。
保存後に書名・期日が変わったり計画・書籍が削除されたりしても、既存dataを削除・書換えしない。
独自通知Model・送信台帳・補助テーブル・新規Migrationは追加していない。

### 14-4. 日次処理・行ロック・再実行

コマンド開始時にCarbonImmutableでAsia/Tokyoの基準日を一度だけ確定する。
実行中に日付が変わっても同じ基準日を使い、アプリ全体のUTC設定は維持する。

1. 進行中かつtarget_dateが基準日より前の候補をID基準で走査する。
2. 計画ごとのトランザクション内で対象をlockForUpdateして再取得し、存在・状態・期日を確認する。
3. 期限切れへ変更し、expired_atがNULLの場合に実際の状態変更日時をUTC保存する。completed_at・既存expired_atを上書きせず、当日期日は失効させない。
4. 失効フェーズの完了後、次の条件で通知候補をID基準で走査する。

| timing | 基準日との関係 | 保存時に必要な状態 |
|---|---|---|
| three_days_before | target_date＝基準日＋3日 | 進行中 |
| on_due_date | target_date＝基準日 | 進行中 |
| three_days_after | target_date＝基準日−3日 | 期限切れ |

基準日−3日の進行中計画は、同一コマンド内で失効してから3日後通知の対象となる。
初めから期限切れの該当計画も対象。完了はすべて対象外で、期日翌日・2日後・4日後等は通知しない。
chunkById(200)を使用し、処理中に対象集合が減ってもOFFSETによる読み飛ばしを起こさない構成とする。

通知処理も計画ごとのトランザクションとし、計画行ロック後に最新状態・期日を再確認する。
通知先と書籍は共有ロック付きで取得し、候補抽出時のModel・関連キャッシュに保存判断を依存させない。
次の全項目が一致する既存通知を確認してから、同じトランザクション内でNotification facadeから同期保存する。

- notifiable_type・notifiable_id。
- 通知クラスReadingPlanReminder。
- dataのreading_plan_id・target_date・timing。

重複確認にもFOR UPDATEを使用し、REPEATABLE READでロック取得前の古い読み取り結果へ依存しない。
既読・未読を問わず送信済みとし、created_atの日付だけでは判定しない。
新しい期日は通知可能だが、以前通知した期日へ戻すと同じtimingは再送しない。期日変更・再開で通知履歴を消さない。

通知保存の障害は当該通知のトランザクションを戻し、例外を握りつぶして成功終了しない。
先に確定した失効と保存済み通知は保持する。同日再実行では期限切れも再抽出して未保存通知を回復し、保存済み通知は重複させない。
日付をまたぐ再実行はその日の対象だけを処理し、未実行日の通知追送・前日通知の回復を保証しない。未処理の失効は次回処理する。

既存CRUDも計画行ロック後に再確認するため、先に確定した読了・期日変更・削除に従って判定する。
削除済みは通知せず、通知確定後の削除では履歴を保持する。バッチ失効が先なら読了は既存Policyで403となる。
DB競合・保存障害は通常の対象外スキップと区別する。実並行処理・負荷試験で保証した記録ではない。

### 14-5. テスト構成・初回25件失敗と修正

| テスト | ケース数 | 主な検証責務 |
|---|---:|---|
| [NotificationHttpTest](../tests/Feature/NotificationHttpTest.php) | 12 | 認証・本人一覧・並び順・GET不変、403／404、既読化・再要求、削除後スナップショット、既存画面のPC／モバイル未読件数、保存障害 |
| [ReadingPlanReminderTest](../tests/Feature/ReadingPlanReminderTest.php) | 39 | 状態別3timing、失効・UTC日時・全カラム保持、重複キー、期日変更、障害回復、基準日固定、候補抽出後の変化、行ロック・トランザクション、チャンク境界 |
| [ReadingPlanReminderScheduleTest](../tests/Feature/ReadingPlanReminderScheduleTest.php) | 4 | コマンド1件登録、毎日20:00・Asia/Tokyo・withoutOverlapping、前後時刻、アプリUTC維持 |

合計55ケース。主要経路はNotification::fake()で完結せず、実際のfacade→DatabaseChannel→DB保存を確認する。
既存DB・キャスト・CRUDテストの責務は維持し、既存テスト・CreatesApplication・RefreshDatabase前の誤接続防止は変更していない。
日時・Model／Connection Dispatcher・クエリログは既存ヘルパーとfinallyで復元する。
イベントによる競合再現テストと、実並行処理試験は区別する。

初回は30成功・25失敗、449 assertions、7.12秒、終了コード1だった。

| 失敗 | 件数 | 原因とSTEP 3-B-1-R1での修正 |
|---|---:|---|
| 全カラム比較 | 15 | 保存直後のModelとDB再取得値でDATE表現・属性順・生成列の有無が異なった。実行前後をQuery BuilderのDB保存値へ統一し、実行前の値と仕様上の変更から期待値を構成 |
| 候補抽出後の変化 | 8 | PendingCommandを返すだけではDispatcher復元後に実行され、再現処理が発火しなかった。監視中のassertExitCode(0)->run()へ変更 |
| ロック前の通知保存 | 1 | 同じ遅延実行により通知保存・既読化が発火しなかった。監視中に明示実行 |
| 重複確認SQLの監視 | 1 | Connection Dispatcher復元後に実行され、外側のModel監視だけが有効だった。監視中に明示実行し、外側のテスト階層＋1の業務トランザクションを厳密確認 |

修正はReadingPlanReminderTestだけ。assertSame、発火確認、状態・日時・削除結果、通知先・data・文言を保持し、ケース削除・スキップ・弱体化は行っていない。
Pint整形後の現在コードも、修正完了時の内容と照合し、空白整形とStrの完全修飾名からimportへの変更以外のロジック変更は確認されなかった。

### 14-6. 品質検証実測・Assertions変動の静的調査

以下はユーザーが実行してSTEP 3-C-2〜4-Aで共有した実測結果であり、今回Codexが再実行・再計測した結果ではない。

| 検証 | 実測値・結果 |
|---|---|
| 追加Feature | 55件成功／516 assertions（12＋39＋4） |
| 全体回帰 | 1,280件、正常成功1,279・既知Sanctum Deprecation 1、17,153 assertions、Failure・Error 0、64.35秒 |
| PHP構文 | 9ファイル成功 |
| Laravel Pint | 268ファイル、違反0 |
| Git Diff Check（ユーザー実行時） | 正常終了 |
| ルート | 通知2件＋読書計画7件、すべてauth:web |
| Command／Schedule | reading-plans:send-reminders、0 20 * * *、Asia/Tokyo |
| DB安全確認 | PASS |

既知Sanctum Deprecationは8-3節の管理対象。新たな実行検証の成功や、未取得の定時起動結果へ読み替えない。

| 全体回帰の実行段階 | ケース数 | Assertions |
|---|---:|---:|
| Issue #92 | 1,225 | 16,554 |
| Issue #93整形前 | 1,280 | 17,057 |
| Issue #93整形後 | 1,280 | 17,153 |

整形前後の差は96 assertions。個別追加テストの516 assertionsと全体回帰は別実行であり、単純合算しない。
静的調査で次のデータ依存の変動経路を確認した。

- [ReviewSeeder](../database/seeders/ReviewSeeder.php)の59行目で各書籍のレビュー数をrand(2, 4)により決定する。
- [DatabaseSeederTest](../tests/Feature/DatabaseSeederTest.php)の260行目以降でレビューごとに6箇所、296行目以降でレビューごとに3箇所と、いいね関連行ごとにassertを実行する。
- [ReviewLikeSeeder](../database/seeders/ReviewLikeSeeder.php)の24行目はレビュー順序の剰余でいいね数を決めるため、レビュー総数の変動が関連行の検証回数にも影響する。
- [FavoriteSeeder](../database/seeders/FavoriteSeeder.php)の件数は会員順に決定され、今回確認した経路を乱数によるお気に入り件数の変動とは扱わない。
- 新規テストにもtimingの対象外分岐、固定データのループ、SQLイベント内のassertがある。固定日時・データセット・監視範囲を確認したが、それだけで今回の96件差を説明したとは扱わない。

変動し得る箇所は特定したが、各実行のテスト別Assertions・生成件数の内訳は未取得であり、96件差の実原因は未確定である。
日付変化・Pint・乱数のいずれかを根拠なく実原因と断定しない。差分調査目的の再テストは行っていない。

### 14-7. 開発環境の実動作確認（ユーザー実測）

検証日：2026-12-03（JST）。以下は共有された手動操作・ブラウザ・DB比較結果であり、今回CodexがDB照会・画面操作した記録ではない。

| 初期状態 | 件数 |
|---|---:|
| users | 6 |
| books | 14 |
| reading_plans | 0 |
| notifications | 0 |

| 確認用計画ID | 書籍 | 期日 | 状態 | 所有者 |
|---|---|---|---|---|
| 2 | 7つの習慣 | 2026-12-06 | 進行中 | user_id 2 |
| 3 | Clean Code | 2026-12-03 | 進行中 | user_id 2 |
| 4 | FACTFULNESS | 2026-12-03 | 完了 | user_id 2 |

| 検証段階 | 実測結果 |
|---|---|
| 初回手動バッチ | 通知2件（3日前1・当日1）、完了計画への通知0。読書計画の全カラム保持。ARTISAN_EXIT_CODE 0 |
| バッチ前ブラウザ | 10／10 PASS |
| 通知表示・既読化 | 11／11 PASS。未読件数0→2→1。通知一覧・別画面で既読状態を保持。既読化302→200。共有範囲で予期しないHTTPエラーなし |
| 同日バッチ再実行 | 計画3件・通知2件、既読1・未読1、新規通知0。計画・通知の全カラム完全一致、UUID・read_at・data・発行日時を保持。ARTISAN_EXIT_CODE 0、COMMAND_EXIT_CODE 0 |

同日再実行後のブラウザ再読み込みは未確認。DB比較の成功を画面再確認済みへ読み替えない。
自動失効・3日後通知は自動テストで確認済みだが、この開発環境での統合検証には含まれない。

### 14-8. 起動方法・最終レビュー・保全

起動手順は[README](../README.md)のMS15節を参照する。
schedule:listは登録確認、reading-plans:send-remindersは全会員のDB状態を変更する手動実行、
schedule:workはスケジューラ常駐起動、実際の日本時間20:00での実行成功は別の確認事項である。
schedule:runも、その時点で実行対象の処理を起動するコマンドであり、登録表示だけを行うものではない。
withoutOverlapping()の登録だけに重複防止を依存させず、手動起動にも計画行ロック・送信済み確認を適用する。

指定9ファイルを直接確認し、Critical 0・Major 0・Minor 0・Suggestion 0、必須修正事項なしと判定した。
認証・所有者・状態・通知契約・日時・競合再確認・障害回復・テスト品質は採用仕様と整合する。
Issue #93のCommit・PR工程へ進める準備を完了とするが、Git操作・Issue Closeはユーザー管理下の別工程とする。
今回の変更はREADME.md・本資料だけ。実装・テスト9ファイルと既存Model・Migration・提供Blade・DB安全機構・AGENTS.mdを保持する。
本工程ではPHPUnit・Pint・Artisan・DB操作・ブラウザ操作を行わず、静的レビューを新たな実行検証の成功とは扱わない。

### 14-9. 未検証事項・Issue #94への引継ぎ

- 実際の日本時間20:00定時起動、およびスケジューラ起動の実測確認。
- 自動失効・3日後通知の開発環境での統合検証。公式Seeder ID 3相当の自動テストと区別する。
- 同日バッチ再実行後のブラウザ再読み込み。
- 実並行処理試験・負荷試験。イベントによる競合再現を実並行処理の検証済みとしない。
- Assertionsの96件変動の実原因。現時点では未確定として管理する。
- PM未回答事項の正式回答・正式承認。ユーザー承認済み採用仕様で進める方針は維持する。
- 新規取得環境での提出前README再現検証。
- [Issue #94](https://github.com/715OXY/bookshelf-app/issues/94)の動的ReadingPlanSeeder・DatabaseSeeder統合・MS15統合検証は未着手。

開発用DBには上記の確認用計画3件・通知2件が残っているとの報告を受領している。
Issue #94のSeeder・統合検証前に、保持・再利用・整理の取扱いをユーザー管理下で決定する必要がある。
今回データ削除・初期化は行っていない。Issue #91・#92の既存設計・検証履歴も保持する。

## 15. Issue #94：動的Seeder・Factory・統合検証（2026-12-04）

### 15-1. 対象・根拠・検証範囲

- 対象：[#94](https://github.com/715OXY/bookshelf-app/issues/94)、動的ReadingPlanSeeder・ReadingPlanFactory・DatabaseSeeder統合。
- ブランチ：feature/issue-94-reading-plan-seeder-integration。
- 基準HEAD：27a8c3edfeba4595a269206f0c7fdd901b478e3a。
- 検証ソース：基準HEADにIssue #94の変更5ファイルを反映した未コミット状態。基準HEAD自体を実装済みコミットとは扱わない。
- 根拠：ユーザー承認済み作業指示、実Factory・Seeder・テスト、既存Model・Cast・Migration・CRUD・通知処理、STEP 3-Dの最終レビュー。
- 開発標準：Laravel AI駆動開発標準 v1.0 — Lite、AGENTS.md v1.2。

以下の実行検証値は、STEP 4-A-1・4-A-2の正式作業指示で共有されたユーザー実測結果である。
今回Codexが再実行・再計測した結果ではない。1〜14節の未実装・未検証の記述は各Issue時点の履歴として保持する。
ユーザー承認済み採用仕様とPM正式回答を区別し、要件Excelの更新停止を維持する。

### 15-2. Factory・公式6件の動的生成

| 実装 | 責務 |
|---|---|
| [ReadingPlanFactory](../database/factories/ReadingPlanFactory.php) | User・Book関連を生成。通常状態はJSTのD+3・進行中。completed()はD-10・完了、読了日時D-5のJST 00:00 |
| [ReadingPlanSeeder](../database/seeders/ReadingPlanSeeder.php) | JST基準日の確定、依存データ確認、公式6件の一括登録 |
| [DatabaseSeeder](../database/seeders/DatabaseSeeder.php) | 既存6種類のSeeder実行後にReadingPlanSeederを呼ぶ |

Factoryは生成時の日本時間を基準にする。ReadingPlanSeederは実行開始時に
Carbon::today('Asia/Tokyo')->toImmutable()でDを一度だけ確定し、相対日付計算でも基準日を変更しない。

| ID（新規スキーマ） | 所有者 | 書籍 | 特定用ISBN | 期日 | 状態 |
|---:|---|---|---|---|---|
| 1 | 山田太郎 | 吾輩は猫である | 9784101010014 | D+3 | in_progress |
| 2 | 山田太郎 | 人を動かす | 9784422100524 | D | in_progress |
| 3 | 山田太郎 | リーダブルコード | 9784873115658 | D-3 | in_progress |
| 4 | 山田太郎 | 7つの習慣 | 9784863940246 | D+7 | in_progress |
| 5 | 山田太郎 | 坊っちゃん | 9784101010021 | D-10 | completed |
| 6 | 鈴木花子 | サピエンス全史 | 9784309226712 | D+5 | in_progress |

全6件で異なる書籍IDを使用する。書名は説明用であり、完全一致を必須としない。
書名変更時も同一ISBNの書籍を使用し、既存書籍情報を上書きしない。
会員はyamada@example.com／山田太郎、suzuki@example.com／鈴木花子の組合せを確認する。
書籍登録者と計画所有者を同一に限定しない。

ID 5のみcompleted_atへD-5のJST 00:00を設定し、既存CastでUTCへ変換して保存する。
他5件のcompleted_atと全6件のexpired_atはNULL。Enumの内部値と既存CHECKを維持する。
active_slotは進行中5件が1、完了1件がNULLとなるDB生成値で、Factory・Seederから直接指定しない。
IDもDB自動採番とし、強制指定・採番リセットは行わない。
初期状態は進行中5件・完了1件・期限切れ0件・通知0件であり、Seeder内でバッチや通知生成を行わない。

### 15-3. 事前確認・トランザクション・再実行制約

ReadingPlanSeederは次の順に処理する。

1. 既存計画があれば書込み前に例外停止する。
2. 必須会員のemail・氏名、必須6 ISBNの存在、異なる6書籍IDを確認する。
3. 検証済み固定定義だけを対象に局所的なunguarded()内でcreate()を6回実行する。

事前確認と6件の登録は同一トランザクション内にあり、途中の保存障害では先行登録もロールバックする。
unguarded()は例外時にも元の状態へ復帰する。通常のModelのfillableは変更せず、HTTP入力へこの解除を適用しない。
会員・書籍を一括取得し、登録ループ内で親を再検索しない。既存会員・書籍・通知を削除・更新しない。

DatabaseSeederの順序はUser → Genre → Book → Review → Favorite → ReviewLike → ReadingPlan。
**DatabaseSeeder全体は非冪等・非原子的である。** ReadingPlanSeederの停止・ロールバックは先行Seederの変更を戻さない。
再実行ではレビュー追加・書籍ジャンル同期等が確定した後に、既存計画のチェックで停止する可能性がある。
既存DBへの再適用範囲はH098の継続確認事項であり、既存開発DBへ安易に再投入しない。

ID 1〜6の再現は新規スキーマでの初回投入が前提。削除・保存失敗後は空テーブルでも採番が1から始まる保証はない。
エラー時は部分適用・履歴・保存値を確認し、無条件の再実行・DB初期化は行わない。

### 15-4. テスト設計とDB安全性

新規[ReadingPlanSeederTest](../tests/Feature/ReadingPlanSeederTest.php)は次の14ケース。

| 検証内容 | ケース数 |
|---|---:|
| Factoryの通常・完了状態、関連、UTC保存・JST取得、生成列 | 2 |
| UTC/JST日付境界の直前・直後、月末・年末 | 4 |
| 必須会員不足2種・氏名不一致・書籍不足 | 4 |
| 書名変更後のISBN特定・既存書籍全カラム保全 | 1 |
| 既存計画・通知の全保存値保全 | 1 |
| 3件目の保存障害、ロールバック、ガード・Dispatcher復元 | 1 |
| ID 1〜6、所有者認可、失効・3通知、既読、同日再実行 | 1 |
| 合計 | 14 |

既存[DatabaseSeederTest](../tests/Feature/DatabaseSeederTest.php)は1ケースを維持し、
計画6件・山田5件・鈴木1件・通知0件の4 assertionsを追加した。追加ケース数には含めない。
対象15ケースはこの既存1ケースと新規14ケースの合計である。
ISBN特定の正常系は承認済み仕様への修正であり、テスト成功だけを目的とする条件の弱体化ではない。

新規スキーマの採番と、外側のテストトランザクションに依存しないSeeder自身のロールバックを確認するため、
新規クラスだけDatabaseMigrationsを使用する。既存クラスのRefreshDatabaseは維持する。

- CreatesApplicationでAPP_ENV=testing・MySQL・SELECT DATABASE()=testingを確認した後にテストのtrait初期化へ進む。
- beforeRefreshingDatabase()でも同条件・設定DB名testing・トランザクションレベル0を確認してからMigrationへ進む。
- DatabaseMigrationsの終了処理はrollbackとRefreshDatabaseState::$migrated=falseを行い、後続RefreshDatabaseの再構築を可能にする。
- 固定時刻はtravelBack()、Dispatcher・ガードはfinallyで復元する。期待値は固定値と実行前のDB保存値から構成し、実行後の値による自己参照やassertSameの緩和は行わない。

phpunit.xml・CreatesApplication・既存DB安全機構は変更していない。
この説明は通常のテスト初期化経路の静的確認であり、今回テスト・Migrationを実行した記録ではない。

### 15-5. 自動テスト・静的品質のユーザー実測

| 検証 | 実測結果 |
|---|---|
| PHP構文 | 対象5ファイル、5/5成功 |
| 対象テスト | 15件成功／1,137 assertions／44.74秒 |
| 全体回帰 | 1,294件：通常成功1,293・既知Sanctum Deprecation 1 |
| 全体Assertions・時間 | 17,575／103.46秒 |
| Failure・Error | 0件 |
| Laravel Pint | 271ファイル、違反0件 |
| Git Diff Check | PASS |

既知Deprecationの内容は8-3節およびAGENTS.mdを参照する。全1,294件が警告なしで成功したとは扱わない。

MS15の追加テスト総数は316件。既存DatabaseSeederTestの追加assertionsを新規ケースに数えない。

| Issue | 追加ケース数 |
|---|---:|
| #91 | 126 |
| #92 | 121 |
| #93 | 55 |
| #94 | 14 |
| 合計 | 316 |

### 15-6. 新規隔離環境の初期投入・保存値確認

既存開発DBを保持し、15-1節の基準HEAD＋変更5ファイルから準備した新規隔離環境でのユーザー実測である。
最終提出コミットの新規cloneによるREADME全手順の再現検証とは異なる。

| 項目 | 実測値・結果 |
|---|---|
| PHP／Laravel／Composer | 8.5.12／10.50.4／2.11.1 |
| Node.js／Vite | 24.22.2／7.3.7 |
| 依存導入 | Composer 115パッケージ、npm 120パッケージ |
| Composer platform requirements | PASS |
| フロントエンドbuild | 成功 |
| Migration／テーブル数 | 14/14成功／Laravel管理テーブルを含め13件 |
| DatabaseSeeder | 7/7成功 |
| 投入日時 | 2026-12-04 09:03:07〜09:03:10 JST |
| ReadingPlanSeeder処理時間 | 17ms |
| 公式計画 | 6件、ID 1〜6。所有者・ISBN・期日・状態・読了／失効日時・active_slotが全件一致 |
| 既存開発DB | 初期投入時の保全比較基準と一致。最終確認の比較範囲は15-9-7節を参照 |
| ソース保全 | 変更5ファイル・lock2ファイルが両環境でSHA-256厳格照合に成功 |

投入直後の実測件数は次のとおり。レビュー38件・いいね55件は今回の実測値であり、毎回の固定件数ではない。

| テーブル | 件数 |
|---|---:|
| users | 5 |
| genres | 10 |
| books | 11 |
| book_genres | 16 |
| reviews | 38 |
| favorites | 19 |
| review_likes | 55 |
| reading_plans | 6 |
| notifications | 0 |

追加確認では、全11書籍のレビュー数2〜4件、会員別お気に入り3／4／5／3／4件、
全38レビューのいいね0〜3件・投稿者本人除外・重複なしを確認した。
この確認を既存Seederの全要件の再検証済みとは扱わない。DB構造の確認範囲は[DB設計](database-design.md)末尾を参照する。

### 15-7. 初期状態のブラウザ統合検証のユーザー実測

初期状態のユーザー確認は21/21項目PASS、スクリーンショット17枚の共有報告を受領した。
後続検証を含む最終集計は15-9-8節の61/61項目・累計35枚を参照する。
画像は今回のCodex作業には提供されておらず、独立した画像再照合は行っていない。

| 確認内容 | 結果・根拠 |
|---|---|
| 本人限定一覧 | 山田5件、鈴木1件のみ表示。ユーザーの画面確認報告 |
| 並び順・状態別フィルター | 期日昇順・状態別表示PASS。ユーザーの画面確認報告 |
| 完了日のJST表示 | 2026-11-29を表示。ユーザーの画面確認報告 |
| 本人編集／他会員編集／完了済み編集 | HTTP 200／403／403、ユーザー実測報告 |
| 未認証アクセス | HTTP 302 → /login。ユーザーのWSL実測で補完 |
| 通知初期状態 | 0件、ユーザー確認PASS |
| 操作前後の保全 | 計画・通知の全保存値SHA-256一致、ユーザーの比較結果 |

### 15-8. Schedule初回登録・Worker初回起動と最終コードレビュー

次は一時15:00設定への変更前に確認した2026-12-04の初回記録であり、ユーザー実測結果である。
本資料更新でWorkerへアクセス・再確認した結果ではない。

| 確認項目 | 実測結果 |
|---|---|
| Laravel実効登録イベント | 1件、reading-plans:send-reminders |
| Cron式 | 0 20 * * * |
| アプリ／Schedule timezone | UTC／Asia/Tokyo |
| withoutOverlapping | true |
| 確認時の次回実行 | 2026-12-04 20:00 JST（同日11:00 UTC） |
| Worker起動 | 2026-12-04 10:16:59 JST |
| 起動後の稼働確認 | 2026-12-04 10:17:25 JST、隔離Worker 1件 |
| 既存開発環境Worker | 上記確認時に検出なし |

初回登録・起動記録と、一時15:00設定での実行・復元の実績（15-9節）は区別する。
この初回確認時点では20:00の実際の定時実行は未確認だった。後続の正式20時補足は16-1節、正式設定での実行方法は[README](../README.md)のMS15節を参照する。

STEP 3-DではCodexが変更5ファイルを直接、読み取り専用で最終レビューした。
Critical 0・Major 0・Minor 0・Suggestion 0、必須実装修正なし、AGENTS.md v1.2適合、作業前後のファイル保全PASS。
Codexは自動テスト・DB操作・Artisan・隔離環境操作を実施しておらず、要件Excel原本の独立した再照合も行っていない。

### 15-9. Schedule経由の実行・通知・再開・最終保全のユーザー実測

STEP 4-A-1では未完了としていた隔離環境の統合検証を、STEP 3-C-3-Eまでの確定結果で更新する。
以下はSTEP 4-A-2で提供されたユーザー実測であり、Codexが今回実行した検証ではない。

#### 15-9-1. 検証時刻の一時変更とSchedule実行

当初は2026-12-04 20:00 JSTの実行を予定したが、提出期限とMS16への早期引き渡しを考慮し、
ユーザー承認により隔離環境のConsole Kernelだけを一時15:00 JSTへ変更した。
変更はdailyAt('20:00')からdailyAt('15:00')への1か所のみで、Asia/Tokyo・withoutOverlappingは維持した。
時刻変更のためにシステム時刻・依存関係・DB初期データを変更していない。
正式開発リポジトリの[Console Kernel](../app/Console/Kernel.php)は20:00 JSTのまま一切変更していない。

| 確認内容 | 実測結果 |
|---|---|
| 隔離Worker再起動 | 2026-12-04 14:17:36 JST |
| 稼働確認 | 2026-12-04 14:17:58 JST、隔離Worker 1件、既存開発環境Workerは検出なし |
| Schedule実行 | 2026-12-04 15:00:00 JST |
| UTCログ日時 | 2026-12-04 06:00:00 |
| コマンド | reading-plans:send-reminders |
| 実行時間・結果 | 354ms、DONE |
| 実行後 | Worker停止を確認 |

これはSchedule経由で実行された結果である。検証後は基準HEADから正式Kernelへ復元した（15-9-7節）。
正式20:00設定の確認・復元と、15:00での実際のSchedule実行を区別する。
**20:00に実際のバッチを実行した記録ではない。**

#### 15-9-2. 自動失効と変更対象外の保存値保全

読書計画総数は6件のまま、ID 3（リーダブルコード）だけが失効した。

| 状態 | 実行前 | 実行後 |
|---|---:|---:|
| in_progress | 5 | 4 |
| completed | 1 | 1 |
| expired | 0 | 1 |

| ID 3のカラム | 実測結果 |
|---|---|
| target_date | 2026-12-01を保持 |
| status | in_progress → expired |
| expired_at | 2026-12-04 06:00:00 UTC |
| updated_at | 2026-12-04 06:00:00 UTC |
| completed_at | NULL |
| active_slot | 1 → NULL |

対象外5計画と、ID 3の変更対象外カラムはすべて保全された。
比較用データの変更対象カラムだけをメモリ上で実行前の値へ戻して求めたSHA-256照合により確認した。

#### 15-9-3. 3種類の通知生成

通知は0件から3件となり、すべて山田太郎宛て・未読で保存された。

| 計画ID | 書籍 | timing | 期日 |
|---:|---|---|---|
| 1 | 吾輩は猫である | three_days_before | 2026-12-07 |
| 2 | 人を動かす | on_due_date | 2026-12-04 |
| 3 | リーダブルコード | three_days_after | 2026-12-01 |

全3件の受信者・通知クラス・UUID・ペイロード・タイトル・本文・期日・未読状態・保存日時が期待値と一致した。
created_at・updated_atは全3件とも2026-12-04 06:00:00 UTC。
通知data・文言の設計は14-3節を参照する。
ID 3の自動失効と3日後通知が同一バッチで成立し、完了済み・対象外計画への不要な通知は生成されなかった。

#### 15-9-4. 通知既読化・他会員認可

鈴木花子による山田太郎宛て通知の既読化POSTはHTTP 403となった。
山田本人は「人を動かす」の当日通知を既読化し、「通知を既読にしました。」の成功メッセージを確認した。

| 確認内容 | 操作前 | 操作後 |
|---|---:|---:|
| 通知総数 | 3 | 3 |
| 既読 | 0 | 1 |
| 未読 | 3 | 2 |
| ナビゲーション未読バッジ | 3 | 2 |

対象通知のread_at・updated_atは2026-12-04 07:04:27 UTC（16:04:27 JST）。
この2カラム以外の全通知保存値はバッチ実行直後と一致し、再読み込み後も既読状態を保持した。

#### 15-9-5. 同日手動再実行

2026-12-04 16:09:12 JSTにreading-plans:send-remindersを手動再実行し、終了コード0を確認した。

| 確認内容 | 実測結果 |
|---|---|
| 新規通知／新規失効 | 0件／0件 |
| 計画／通知総数 | 6件／3件 |
| 既読／未読 | 1件／2件 |
| 実行前後の保存値 | 計画・通知の全保存値SHA-256が完全一致 |
| ブラウザ再読み込み | 状態が一致 |

UUID・通知本文・read_at・created_at・updated_atを含めて保全された。
これは同日逐次再実行の冪等性確認であり、実際の同時実行による競合試験の完了を意味しない。

#### 15-9-6. 期限切れ計画の期日変更・再開

ID 3（リーダブルコード）の期限切れ状態での読了操作はHTTP 403、編集画面はHTTP 200。
期日変更後はHTTP 302 → 200となり、「読書計画を更新しました。」を確認した。

| カラム | 更新前 | 更新後 |
|---|---|---|
| target_date | 2026-12-01 | 2026-12-10 |
| status | expired | in_progress |
| expired_at | 2026-12-04 06:00:00 UTC | NULL |
| completed_at | NULL | NULL |
| active_slot | NULL | 1 |
| updated_at | 2026-12-04 06:00:00 UTC | 2026-12-04 07:14:39 UTC（16:14:39 JST） |

created_at・所有者・書籍・IDは変更なし。全6計画の期待する変更カラム以外の全保存値を保全した。
最終状態は進行中5件・完了1件・期限切れ0件で、計画総数6件を維持した。
通知3件も全保存値を維持し、既存のリーダブルコード通知には旧期日2026-12-01が保持された。
発行済み通知が計画変更後もスナップショットを保持する設計と一致した。

#### 15-9-7. Kernel復元と最終保全

最終確認日時は2026-12-04 16:33:17 JST。以下はユーザーの復元・確認結果である。

| 確認内容 | 確定結果 |
|---|---|
| 正式Kernel | 検証中も20:00 JSTのまま変更なし |
| 隔離Kernel | 基準HEADから20:00 JSTの正式Kernelへ復元 |
| Kernelの照合 | 両環境のKernelが基準HEADとバイト単位で一致 |
| PHP構文チェック | PASS（ユーザー実行） |
| 最終Schedule | イベント1件、0 20 * * *、Asia/Tokyo、withoutOverlapping=true |
| Schedule Worker | 両環境とも検出なし |
| 追加バッチ | 未実行 |
| 隔離DBの最終保存値比較 | 再開後の比較基準と完全一致 |
| 既存開発DB | 下記範囲で比較基準と一致 |
| 実装5ファイル・lock2ファイル | 両環境でSHA-256厳格照合成功 |
| 正式資料・AGENTS.md | Kernel復元操作の前後で不変 |
| COMMAND_EXIT_CODE | 0 |

既存開発DBの保全確認範囲は、users・booksの件数と、reading_plans・notificationsの件数および全保存値ハッシュである。
**全テーブルの全保存値を確認した記録ではない。**
Kernel復元前後の資料不変は上記ユーザー操作の確認であり、その後の本資料更新とは分けて扱う。
今回Codexは隔離環境・Docker・DB・Workerへアクセスせず、正式リポジトリ内の資料更新と保全確認だけを行う。

#### 15-9-8. ブラウザ統合検証の最終集計

| 検証段階 | 合格数 | 項目数 |
|---|---:|---:|
| Seeder投入後の初期状態 | 21 | 21 |
| 日次バッチ実行後 | 14 | 14 |
| 通知既読化・他会員認可 | 10 | 10 |
| 同日再実行後・計画再開 | 16 | 16 |
| 合計 | 61 | 61 |

ユーザーから、確認結果・共有画像・WSL実測に基づく61/61項目PASS、スクリーンショット累計35枚の報告を受領した。
画面表示・メッセージ・未読バッジ・再読み込みはブラウザ確認報告、保存値・ハッシュ・復元はWSL実測報告として記録する。
HTTPステータスは共有された実測値に従い、未認証HTTP 302 → /loginは15-7節のWSL実測補完記録を保持する。
今回Codexへ画像実ファイルは提供されておらず、独立した画像再照合は行っていない。画像の作成・移動・Git登録も行わない。
15-5節の自動テスト・Pintと15-8節の最終コードレビュー結果は維持する。検証済み実装に変更はなく、再実行は行わない。

### 15-10. PM未回答・残存確認事項

| 項目 | 採用仕様・管理状態 |
|---|---|
| H123 | テーブル仕様書はユーザー承認済み採用仕様。PM正式確認・承認は未取得 |
| H127確認案 | 期限切れ計画の読了操作を403で拒否。ユーザー承認済み、未登録・PM未回答 |
| H128確認案 | 完了済み計画の直接編集を403で拒否。ユーザー承認済み、未登録・PM未回答 |
| H129確認案 | UTC保存・JST業務日付と表示。ユーザー承認済み、未登録・PM未回答 |
| H130確認案 | 重複防止・未実行日の取扱い。ユーザー承認済み、未登録・PM未回答 |
| 英語の403画面 | 既存の標準例外処理と整合。日本語メッセージ要件の適用範囲を確認する。明示的根拠なしに必須修正とはしない |
| 別タブのPage Expired | 発生元・原因未確認。根拠なくIssue #94の実装不具合と断定しない |

H127〜H130は正式ヒアリング済みではなく、未登録・未回答の確認案として管理する。
既存のPM回答・確認事項の履歴は保持し、ユーザー承認をPM正式承認へ読み替えない。
2026-12-03の進行方針に従い、PM未回答だけを理由に開発を停止しない。
要件Excelの更新停止方針は維持する。

#### MS16への引継ぎ・継続管理

- 当時は正式20:00 JST実起動が未確認だった。一時15時を代用せず、後続16-1節の正式20時補足証跡により確認した。
- 実際の同時実行による競合試験は未実施。同日逐次再実行の成功と区別する。
- PM未回答事項の正式承認、H123の正式確認、H127〜H130確認案、日本語403要件・Page Expiredの原因は継続管理する。
- 最終提出コミットからの新規cloneによるREADME再現性検証は未実施。今回の未コミット実装を含む隔離検証とは異なる。
- 当時未実施だった最新カバレッジはMS16へ引き継ぎ、16-3節の対象Commitで測定した。

docs/design/はCodex専用のローカル作業フォルダで、正式提出成果物・ステージング対象に含めない。
正式資料はこのフォルダへ依存しない。当時は.git/info/exclude登録を後続工程とした。2026-12-05時点では除外登録済みと確認し、今回その設定・内部Excelを変更していない。
STEP 4-A-2で資料・統合検証記録を確定し、MS16へ引き渡す。Commit・Push・Issue Closeはユーザー管理下の別工程とする。

## 16. 正式20時補足・MS16検証結果（2026-12-05追記）

15節までのMS15当時の対象版・実測値・確認履歴を保持し、後続結果を追記する。
以下はユーザー実行と承認済み検証記録に基づく。今回の資料更新でCodexがバッチ・DB・テストを再実行した結果ではない。

### 16-1. MS15正式20:00 JSTの補足検証

2026-12-04、既存MS15隔離環境の正式設定で実起動を確認した（ユーザー補足報告）。

| 項目 | 結果 |
|---|---|
| Schedule | 毎日20:00 JST、0 20 * * *、Asia/Tokyo、withoutOverlapping=true |
| Worker／実行 | 起動19:57:54 JST、コマンド実行20:00:00 JST（11:00:00 UTC） |
| コマンド | reading-plans:send-reminders、256ms DONE |
| 新規通知／新規失効 | 0件／0件。同日先行処理後の再実行として確認 |
| 終了・保全 | COMMAND_EXIT_CODE=0、総合PASS、両環境Worker停止確認済み |
| 最終確認／次回予定 | 2026-12-04 20:06:34 JST／確認時点では2026-12-05 20:00 JST |

15:00の一時設定では失効1件・3種類の通知生成と、後続の既読化・再実行・再開を確認した。
正式20:00は実起動・同日再実行・新規0件・保存値保全の証跡であり、20時に新規失効や3通知を生成した検証とはしない。

隔離DBは計画6件（進行中5・完了1・期限切れ0）、通知3件（既読1・未読2）。
計画・通知の全保存値SHA-256は前後完全一致し、既読日時2026-12-04 07:04:27 UTCを維持した。
既存開発DBはusers・books件数、reading_plans・notifications件数と全保存値ハッシュが比較基準と一致した。全テーブル全保存値の確認ではない。
正式・隔離KernelのSHA-256一致、正式Schedule変更なし。既存コンテナ起動のみで復旧し、DB初期化・Seeder再実行・実装/テスト/資料変更はなかった。
補足終了時の正式リポジトリはHEAD750a436、Issue #99作業ブランチ、cleanという当時の報告である。今回の文書編集後のGit状態とは区別する。

### 16-2. Issue #101の補完結果

読書計画登録・期日更新・読了・削除・通知既読化について、有効・欠落・不一致トークンの15ケース・428 assertionsを追加し成功した。
419は採用品質設計で、H054の具体的なコード指定・明示承認とは区別する。
失効保存UPDATE前後の障害注入2ケース・172 assertionsでは、先行処理保持、当該rollback、例外伝播、同日復旧、既存通知2件・新規3件、再々実行時の日時・保存値保持を確認した。
両検証の全保存値比較はbooks・reading_plans・notificationsの3表に限定する。
RefreshDatabase外側transaction内の検証であり、実並行競合、独立した永続Commit、別接続可視性、実環境DB復旧の保証ではない。Service未実行79行の検証にも置換しない。

### 16-3. Issue #102の最新全体検証

2026-12-05 JST、対象Commit `12e3b68aae47f692f0239c3712cd79f8bc08bf06`。
全体131クラス・1,313ケース・18,206 assertions、通常成功1,312・既知Deprecation付き1、Failure／Error／Skipped各0。
Coverage付き回帰も同一ケース集合。app全体82ファイル、Line96.05%（1,558／1,622行）、Method93.36%（197／211）、Class83.78%（62／74）。
Pint272ファイルPASS・違反0。既知Sanctum警告は残存する。
PHPUnit直接実行による数値基準達成であり、正式記載のArtisan経由と同じコマンドの実績とはしない。
15節の1,294件・17,575 assertions等は当時の記録として維持する。

### 16-4. 継続確認と資料状態

[MS16統合検証記録](ms16-integration-verification.md)に対象版、証跡、未実行64行・17ブロック、TC／SCの部分検証を集約する。
GAP-03〜06は対応する検証を完了、GAP-08は上記既存補足で解消。GAP-07の限定範囲、H123、H127〜130、SD-26、未観察画面、既知警告、新規clone再現、実DB復旧等は継続する。
STEP 6-BのExcelは中間版・条件付きPASS。Work独立集計で183数式キャッシュとの一致を確認したという報告を受領したが、実Excel再計算ではない。
STEP 6-C当時の38セルは6-D-1で補正した。前回6-D-3は保存版未検出で保留したが、2026-12-06に実機再確認・2シート印刷範囲補正・保存が完了し、6-D-3-R1で保存版の内容・キャッシュ・印刷設定を照合して内部管理用確定版として採用した。実機操作はユーザー、保存ファイル検証はCodexによる。版・サイズ・SHA-256と前回保留の履歴はMS16統合検証記録13節を参照。過去GAP-15/V22と最終提出資料の印刷検品は区別する。
AC-01〜04は記録された検証範囲で適合、STEP 6の資料検証範囲は完了。STEP 7・最終提出Commit・Issue #102のGit終了処理・MS16全体の最終承認は未完了である。

## 17. MS17：指定文言と最終化（2026-12-07）

- 新規登録の書籍未選択は「書籍を選択してください。」。
- 新規登録の進行中重複は「この書籍は既に進行中の読書計画が存在します。」。
- StoreReadingPlanRequestのmessagesを事前検証とReadingPlanControllerの指定UNIQUE競合後の処理で共用する。重複判定・DB制約・トランザクションは維持する。
- 更新時の再開重複は既存の「この書籍には既に進行中の読書計画があるため、期日を変更できません。」を維持する。M186の追加変更は行わない。
- 本人通知の既読化はNotificationPolicyで通知先の型・ID一致を確認する。ロック、初回read_at保持、関連削除後の通知履歴保持を維持する。
- 毎日20:00 JSTのSchedule、DBへの同期通知、失効・再通知抑制・Seeder6件の既存採用仕様は維持する。今回、実環境の日次バッチを再実行した結果ではない。
- DB設計はSTEP 4-C-3の完成資料を保全し、PMの詳細承認範囲とOXYの採用判断を区別する。
- 最新の自動テスト・Coverage・Pintと残課題は[MS17最終化記録](ms17-finalization.md)に独立して記録する。
