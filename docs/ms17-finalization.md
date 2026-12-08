# MS17：提出候補の統合最終化記録（2026-12-07）

## 1. 対象と総合判定

**条件付きで提出候補として利用可能。** 自動回帰・Coverage・Pintは成功した。最終提出コミットからの独立環境再現、実画面の最終確認、提出用Excelの反映・印刷確認と最終Git操作・提出はOXYの残作業である。

- 対象：/home/oxy/projects/bookshelf-app
- ブランチ：feature/issue-108-final-requirements-alignment
- 基準HEAD：4fd21bff8f6c6dbe726533e4c74905b02a380565
- AGENTS.md正本：v1.2。統合最終化指示と追加18・19節を適用した。
- 開始状態：追跡済み31ファイル・447行追加／135行削除、未追跡NotificationPolicy.php 18行、ステージなし。
- 開始時全追跡差分SHA-256：d80a936e3b83f6252bcb6b266f61dd97492166f7ec63acf0f9193948e1925a95
- 先行18ファイル除外差分：50dd6ff97b1d76424a2a20a5b2e98d3bed51cd41de4b954a1a55483a9c9608cb
- DB設計：956bf10c3c5285a67ed15426f4c4ae35627fe6cddf676a755496b491754ff26c
- Policy：1c360840db3961f11d79d18e27581a56e490cb4759719accf731ee0c91b6549a
- すべて開始時期待値に一致。旧STEP 5-B-2-Rをやり直さず、既存変更を保全した。

今回、実装コード・テストソースの追加修正は行っていない。後続変更はREADME・設計／履歴Markdownだけであり、自動検証対象のコードを変えていない。

## 2. ソース監査と承認範囲

| 確認事項 | 確認した根拠・範囲 |
|---|---|
| 認証・認可 | Webのauth:web、API書込みのauth:sanctum、Book／Review／ReadingPlan／Notification Policyと呼出箇所 |
| 入力・応答 | API／Web FormRequest、共通Renderer、ISBN Handler、出版日必須と既存NULL読取、JSON完全一致の回帰 |
| 整合性 | BookWriteService、Webの書籍／レビュー処理、読書計画の競合分類、通知既読化のロックとPolicy |
| バッチ・レポート | ReadingPlanReminderService、Console Kernel、本人レビュー取得と集計Service・Controller |
| 取得効率 | 既存一覧・詳細・ジャンル・ランキング等のSQL件数回帰を全体テスト内で実行 |
| 漏洩・デバッグ | app・routes内のdd／dump／var_dump／print_r等を検索。不正レスポンス・SQL・内部例外非公開の既存回帰 |
| 技術・構成 | composer.json／lock、package.json／lock、compose.yaml、既存のRequest／Service／Resource／Policy構成 |
| DB・Blade | STEP 4の照合結果を再利用。DB設計Markdown、Migration・Model、提供Bladeは今回変更なし |

確認範囲で、提出のために実装を追加修正すべき明確な不適合は検出しなかった。網羅的な侵入試験、正式要件Excelの全セル再監査、実Schema再照合、提供元全履歴との完全比較を行ったとの意味ではない。

DBのNULL許可、HTTPステータス、正常200・201・204、所有者認可、401→404→403→422、項目別422、外部キー・トランザクション、提供Bladeを維持する。API単一error等の採用はOXYの設計承認であり、PMによる追加明示承認とは区別する。

## 3. DB安全確認

実環境設定ファイル・バックアップ・設定キャッシュ・環境変数一覧は読み取っていない。

1. phpunit.xmlのAPP_ENV・DB接続関連のforce=trueを直接確認。
2. tests/CreatesApplication.phpがRefreshDatabase等より前にtesting環境・MySQLの実SELECT DATABASE()結果を検証することを確認。
3. 通常起動をSail経由でbootstrapし、非testing環境・mysql・設定DB名laravel・実SELECT DATABASE()のlaravel一致だけを判定。結果のみPASSとして表示（終了0）。
4. RefreshDatabaseを使わないDatabaseConnectionTestをSail経由で実行し、実接続先testingを確認。1件・6 assertions、終了0。
5. その後に対象回帰・全体回帰・Coverageを実行した。開発DBのMigration・Seeder・バッチ、初期化・削除は実行していない。

通常起動確認用PHPは設定値や例外本文を表示せず、比較結果だけを出力した。現在の開発DB全テーブル・全保存値の前後ハッシュを採取した検証ではない。

## 4. 品質検証

### 対象版

検証中・検証後にPHP実装／テストを変更していない。対象版は基準HEADに既存PHP変更を加えた作業ツリーであり、HEAD単独の結果ではない。

- コード差分SHA-256：ec8b3a6d92cd815ccd5b3361ea575e398ed2e2e2f5013c3fab6381feef9e9c1a
- 算出対象：git diff --binary HEAD -- . ':(exclude)*.md'
- 未追跡NotificationPolicy.phpのSHA-256は第1節の値を併用する。
- 文書は実行中・実行後に整備したため、最終の全差分ハッシュとコード検証対象ハッシュを区別する。

### 実行コマンドと結果

いずれもリポジトリ直下からSail経由で実行した。

| 検証 | 実行・結果 | 終了コード |
|---|---|---:|
| DB接続 | ./vendor/bin/sail artisan test --filter=DatabaseConnectionTest：1件・6 assertions成功 | 0 |
| 対象回帰 | 下記16クラスを--filter='(クラス名のOR結合)::'で実行、すべて成功 | 0 |
| 通常全体回帰 | ./vendor/bin/sail artisan test --compact --log-junit storage/logs/ms17-normal.junit.xml：131クラス・1,348ケース・18,620 assertions | 0 |
| Pint | ./vendor/bin/sail pint --test：273ファイル、規約違反0、自動整形なし | 0 |
| Coverage付き全体回帰 | 下記コマンド：同一1,348ケース・18,605 assertions、Failure／Error／Skipped各0 | 0 |

```bash
./vendor/bin/sail exec -T -e XDEBUG_MODE=coverage laravel.test \
  php -d pcov.enabled=0 vendor/bin/phpunit \
  --coverage-clover storage/logs/ms17-coverage.xml \
  --coverage-text=storage/logs/ms17-coverage.txt \
  --log-junit storage/logs/ms17-coverage.junit.xml \
  --display-deprecations
```

新規拡張・依存関係は導入していない。既存Xdebug 3.5.3をプロセス限定で有効化し、同プロセスだけPCOVを無効化した。PHP 8.5.12、PHPUnit 10.5.66で計測した。Artisanの--coverageと同じコマンドを実行した記録ではなく、従来採用方式による同一Suiteの測定である。

通常回帰は通常成功1,347・既知Deprecation付き1、Failure／Error／Skipped各0。Coverageも同じケース集合であることをJUnitで照合した。両実行を合算しない。アサーション15件の差はDatabaseSeederTestの初期データ検証1ケースだけにあり、ランダムな初期レビュー等の件数に依存する。検証条件は変更していない。

Deprecationは既知のSanctum HasApiTokens.php:46、createTokenの$expiresAt暗黙Nullable宣言1件。同じBookTestから検出され、依存更新・vendor直接修正・警告抑制は行っていない。新規警告・失敗は検出されなかった。

```text
Tests\Feature\Api\V1\ApiExceptionTest
Tests\Feature\Api\V1\BookShowTest
Tests\Feature\Api\V1\BookTokenAuthenticationTest
Tests\Feature\Api\V1\BookApiAuthorizationTest
Tests\Feature\Api\V1\BookApiIntegrationTest
Tests\Feature\Api\V1\ApiRateLimitTest
Tests\Feature\Api\V1\BookReadIntegrityTest
Tests\Feature\Api\V1\ApiExceptionSafetyTest
Tests\Feature\Api\V1\BookWriteExceptionSafetyTest
Tests\Feature\Api\V1\BookWriteTransactionTest
Tests\Feature\Api\V1\BookWriteConflictTest
Tests\Feature\IsbnLookupTest
Tests\Feature\ReadingPlanValidationTest
Tests\Feature\ReadingPlanWriteIntegrityTest
Tests\Feature\BookPublishedDateTest
Tests\Feature\Api\V1\BookWriteRequiredInputTest
```

初回対象回帰の件数は独立したJUnitを保存していないため、その実行単独の数値として補完しない。全体回帰JUnitの同16クラスは304ケース・3,605 assertionsだった。

対象回帰で実行したコマンド：

```bash
./vendor/bin/sail artisan test '--filter=(ApiExceptionTest|BookShowTest|BookTokenAuthenticationTest|BookApiAuthorizationTest|BookApiIntegrationTest|ApiRateLimitTest|BookReadIntegrityTest|ApiExceptionSafetyTest|BookWriteExceptionSafetyTest|BookWriteTransactionTest|BookWriteConflictTest|IsbnLookupTest|ReadingPlanValidationTest|ReadingPlanWriteIntegrityTest|BookPublishedDateTest|BookWriteRequiredInputTest)::'
```

Renderer追加15条件は、テスト用HttpExceptionによる契約・HTTPヘッダー保持・内部情報非公開の検証である。実際のインフラ障害経路をすべて実測したとの意味ではない。

### Coverage

| 指標 | 今回の結果 |
|---|---|
| appファイル | 83 |
| 行 | 96.67%（1,569／1,623）、未実行54行 |
| メソッド | 93.87%（199／212） |
| クラス | 84.00%（63／75） |

80%以上の行数目標を満たす。未実行54行・全分岐の正しさ、BladeやMigration、ブラウザーの動作、負荷・実並行・実DB復旧を保証する数値ではない。MS16の96.05%・未実行64行は当時の対象版の履歴として保持する。

### 既存環境のHTTP確認

読取専用GETで/・/login・/api/v1/booksの200を確認。/api/v1/nonexistentは404かつJSONが{"error":"指定されたAPIは存在しません。"}に一致した。応答の業務データや認証情報は共有していない。画面の目視・実キーによるGoogle Books通信・実時刻のバッチ再検証は行っていない。

### 証跡

既存のGit無視対象storage/logsへ保存した。提出物への自動追加はしない。

| ファイル | SHA-256 |
|---|---|
| ms17-normal.junit.xml | f1dcb3a5f62e314c09965f2354a6e67322d60167e47049e09826382c1cb0d1b8 |
| ms17-coverage.junit.xml | 8d18f2c02cf5f050edb79bd110790c417c359666d01b324a123936e9e0f133d3 |
| ms17-coverage.xml | 2e16d796ba479a911811d994436d20b6d880db44aeaa3fd18d2fbee88fb19413 |
| ms17-coverage.txt | d01fe3c31108c33f73ee9429aa080690c187694334ca5ac3452490cf158a51b2 |

## 5. README最終化

### 参考READMEの直接参照と構成比較

[公式参考README](https://github.com/Estra-Coachtech/coachtech-mockcase-2/blob/main/README.md)をGitHub連携で直接取得した（blob SHA b433ae29461c0d3c467160997e164b2797bd7a59）。Web取得時は本文が表示されなかったため、本文取得済みのGitHub連携結果を使用した。推測で構成を補っていない。

| 参考の大項目 | Bookshelfでの対応 |
|---|---|
| 技術、環境構築、テスト | 同じ順序で掲載し、実lockfile・Sail構成へ置換 |
| テーブル仕様、ER図 | 詳細表の重複掲載を避け、現行9表のDB設計・ER図へリンク |
| API、ログイン情報、URL | 同じ順序で掲載。Bookshelfの実ルート・初期会員を使用 |
| 作成者 | 当該PJの作者情報を転用しないため省略 |

### 最終の見出し一覧

```text
Bookshelf
使用技術
環境構築
  1. リポジトリの取得・設定
  2. Composer依存の導入
  3. Sailのビルド・起動
  4. キー生成・初期データ投入
  5. フロントエンドのビルド
テスト実行
テーブル仕様
ER図
APIエンドポイント一覧（応用）
  トークンの利用
  ISBN検索・Google Books API
  読書計画・通知
ログイン情報
URL
```

### 追加・簡略化と理由

- 旧885行のREADMEから、構築・起動・主要機能確認に必要な説明へ整理した。PM質疑・Issue／STEP・過去Gitハッシュ・検証件数・Coverage実績・全API例をREADMEへ列挙しない。
- 既存の設計・検証履歴を失わないよう[旧README](readme-history.md)へ本文を保存し、docs内リンクだけ保存先に合わせた。
- vendorなしで実行できるComposer用Docker導入を先に置き、Composer依存→Sailビルド→起動→キー・DB→npm ci・ビルドの順を明示した。
- 新規空DBと既存開発DBを区別し、Seederの非冪等・部分適用・再実行制約を短く記載。破壊的DBコマンドは通常手順へ含めない。
- 本PJの実設定に従い、作成用php82-composerと実行用PHP 8.5を区別する。参考PJのPHP版やメール機能を転用しない。
- Node 24は既存Sail runtimeの既定。package-lockのVite／Laravel Vite plugin要件は^20.19.0 || >=22.12.0と確認した。
- Bearer発行・利用・失効、Google Booksのキー、ISBN検索、DB通知・Scheduleだけを利用に必要な補足として追加した。

### ER図・リンク・再現性の区分

既存[DB設計](database-design.md#2-er図)の業務9表Mermaidへの明確な参照を採用し、新しい図は生成していない。DB設計は変更せず保全した。今回、Mermaidの描画結果を目視確認していない。

- A：READMEと実ファイル・依存定義・Migration／Seeder・コマンド実装の静的照合を実施。
- B：既存環境で自動テスト・Pint・Coverage・限定HTTP応答を確認。
- C：最終提出コミットを新規取得した独立環境での構築・初期投入・ビルド・画面確認は未実施。

.env.exampleと設定参照コードだけを調査し、実.env等は取得していない。外部イメージの取得、依存導入、フロントエンド新規ビルド、空DBへの全手順は今回実行しておらず、静的整合をクリーン再現成功へ読み替えない。README全差分はgit diff HEAD -- README.mdで確認できる。

## 6. 独立環境の再現手順と追加承認

統合最終化指示11節に従い、別ディレクトリ・新規clone・依存導入・独立Docker環境・新規DBの実作成は保留した。現在の開発コンテナや業務DBを使って代替初期化しない。

OXYの操作再開後に次を行う。

1. 最終レビュー・Git反映後、提出対象コミットを確定する。
2. /home/oxy/projects/bookshelf-ms17-clean等、元リポジトリと異なる保存先に当該コミットを取得する。
3. COMPOSE_PROJECT_NAME=bookshelf_ms17_clean、アプリ18080・DB13306・Vite15173・phpMyAdmin18081等の未使用ポートを採用し、別コンテナ・別名前付きボリュームに分離する。
4. ビルドするアプリイメージも分離する場合は、独立clone内だけのCompose overrideでimage名をsail-8.5/bookshelf-ms17-clean等へ変更する。既存のcompose.yamlは変更しない。追加設定・実行はOXYの承認後とする。
5. OXYが.env.exampleから.envを作成し、UID／GID・上記隔離値・APP_URLを設定する。実キー・秘密情報はAIへ共有しない。
6. READMEのComposer導入から初回Migration／Seeder・npm ci・build・接続までを順に実行する。起動前にComposeのプロジェクト・ポート・ボリュームが独立していることを確認する。
7. 開発DBlaravelとテスト実接続先testingを確認し、安全確認テスト→全体テストを実行する。
8. 初期会員ログイン、書籍登録更新削除、公開GET、Bearerの発行・利用・失効、ISBNキー未設定／設定後、読書計画・通知、手動バッチ・Scheduleの主要導線を確認する。新規環境のバッチは計画・通知を書き換える。
9. 対象コミット、全コマンド・終了コード・画面結果・残事項を記録し、提出版との一致を確認する。変更した場合は影響する工程を再実行する。

既存開発DBへのSeeder再適用、migrate:fresh、ボリューム削除はこの手順に含めない。独立cloneで成功してからC完了と判定する。

## 7. Excel担当への引継ぎ

今回、正式要件原本・提出用Excelを変更していない。セル位置は受領済み指示のものを再掲し、今回Excel原本を開いて再確認した座標ではない。

| 反映先 | 確定反映内容 |
|---|---|
| シート8-1 K149 | ISBN該当なし：「書籍が見つかりませんでした。」 |
| シート8-1 K153・K161 | ISBN対象5XX：「API通信エラーが発生しました。」。HTTP 500／502／503／504の分類を維持 |
| シート8-1 K176 | 書籍未選択：「書籍を選択してください。」 |
| シート8-1 K179 | 登録時重複：「この書籍は既に進行中の読書計画が存在します。」 |
| シート8-1 出版日欄 | Web/API登録更新で必須、既存DB NULL許可とNULL読取を維持。今回座標は未特定 |
| シート13 F91・F123 | 401：{"error":"Unauthenticated."} |
| シート13 F125 | 403：{"error":"この操作を実行する権限がありません。"} |
| シート13 F59・F124 | 書籍不存在404：{"error":"書籍が見つかりませんでした。"} |
| シート13・詳細版 | 単一error／項目別422のmessage＋errors、DELETEの共通異常応答・成功204、5XX適用境界 |
| シート13 AP06・AP07 | AP06は認証説明で独立エンドポイントなし。AP07はWeb認証付きGET /books/isbn/{isbn}、公開APIのBearerとは区別 |
| シート10-1 | 出版日任意成功ケースを必須拒否・既存NULL読取へ更新。指定文言・JSON・認証優先順位・ヘッダー・ロールバックを反映 |

項目別422の正確な例：
```json
{"message":"入力内容に誤りがあります。","errors":{"title":["タイトルは必須です。"]}}
```

単一422は{"error":"入力内容に誤りがあります。"}、未定義API404は{"error":"指定されたAPIは存在しません。"}、対象5XXは{"error":"API通信エラーが発生しました。"}。全ステータスの現行値は[API設計](api-design.md)を参照。仕様書へ監査履歴や過去テスト件数を過剰に掲載しない。

## 8. 残課題・Issue対応

| 対象 | 今回の到達点 | 残作業 |
|---|---|---|
| #108 | 承認済みAPI・出版日・読書計画仕様、限定ソース監査、README／設計資料整合、自動回帰 | Excel担当の反映、未回答項目・承認範囲の最終判断 |
| #109 | READMEのゼロからの静的手順と隔離再現計画 | 最終提出コミットを独立cloneしたC検証 |
| #110 | 全体回帰、行Coverage80%以上、Pint、限定HTTP応答 | 実画面・必要な実APIの最終確認、対象コミット固定 |
| #111 | Git差分・追跡対象・候補と残作業を整理 | 最終レビュー、Commit／Push／PR／Merge、閲覧条件・資料版・提出時刻／方法確認、提出・受領 |

- 解消した範囲：承認済みのAPI単一エラー・5XX、ISBN404／5XX、読書計画2文言の実装と今回の自動回帰、現行README・設計説明の不整合。
- 既存証跡の再利用：STEP 4のSchema照合、MS15の15時隔離検証と正式20時再実行の限定証跡、MS16履歴。
- 判断保留：H127の出版日欠落時の旧入力／検索条件処理、M186の更新時再開重複、レビュー投稿評価文言、DB詳細設計のPM承認範囲。独自変更しない。
- 提供Blade制約：固定通信エラー文言・ISBN入力反映の既存挙動を維持する。提供Bladeを直して残件解消とはしない。
- 未実施：独立clone再現、最新画面の目視、実キーによるGoogle Books、実並行・負荷、開発DB全保存値比較・実復旧、提出用Excel最終表示／印刷確認。
- 任意改善：MS16の未実行行補強候補等は今回追加していない。Coverage数値を上げるためのテスト追加・除外はしない。
- 既知Sanctum Deprecationは残存。依存更新・vendor改変には別途承認が必要。
- 確認範囲では新たな提出必須のソース修正は検出されなかった。残存事項の受容と提出可否はOXYが最終判断する。

GitHub Issueの状態変更、ブランチ操作・ステージング・Commit・Push・PR・Merge・最終提出は実施していない。AGENTS.md、依存・lockfile、Docker設定、提供Blade、正式Excelは変更していない。

## 9. 最終Git確認

- 追跡済み変更36ファイル、653行追加・944行削除。未追跡は既存Policyと新規Markdown2ファイルの計3件。上記行数に未追跡ファイルは含まない。
- 今回の変更はREADMEと既存設計／検証Markdown4件、新規の最終化記録・旧README保存版。実装コード・テストは先行状態のまま保全した。
- 今回変更した追跡Markdown5件を除外した差分SHA-256は開始時のd80a936e3b83f6252bcb6b266f61dd97492166f7ec63acf0f9193948e1925a95と一致。
- 全追跡差分SHA-256：896e44b0fcf114fd7777ca279bfcd3fd1c5b0300f94e6a8ced1db6b78be29886。
- docs/database-design.mdとNotificationPolicy.phpの保全ハッシュは開始時と一致。
- README・今回更新／追加したMarkdownのローカル参照先ファイルに欠落なし。Mermaid描画は未確認。
- ブランチ・HEAD・ステージ状態を維持。提供Blade・Model・Migration・依存／lockfile・Docker設定・AGENTS.mdのHEAD差分なし。
- git diff --check HEADは終了0。未追跡ファイルの内容も個別確認した。

以下はリポジトリ直下を基準とする全変更ファイル一覧（先行作業を含む）。新規Markdownは最終提出資料として採用するかOXYがレビューする。

```text
README.md
app/Exceptions/ApiExceptionRenderer.php
app/Exceptions/Handler.php
app/Http/Controllers/Api/V1/BookController.php
app/Http/Controllers/BookController.php
app/Http/Controllers/NotificationController.php
app/Http/Requests/Api/V1/StoreBookRequest.php
app/Http/Requests/Auth/RegisterRequest.php
app/Http/Requests/StoreBookRequest.php
app/Http/Requests/StoreReadingPlanRequest.php
app/Providers/AuthServiceProvider.php
app/Services/GoogleBooksService.php
docs/api-design.md
docs/book-management.md
docs/database-design.md
docs/ms16-integration-verification.md
docs/reading-plan.md
tests/Feature/Api/V1/ApiExceptionSafetyTest.php
tests/Feature/Api/V1/ApiExceptionTest.php
tests/Feature/Api/V1/ApiRateLimitTest.php
tests/Feature/Api/V1/BookApiAuthorizationTest.php
tests/Feature/Api/V1/BookApiIntegrationTest.php
tests/Feature/Api/V1/BookReadIntegrityTest.php
tests/Feature/Api/V1/BookShowTest.php
tests/Feature/Api/V1/BookTokenAuthenticationTest.php
tests/Feature/Api/V1/BookWriteConflictTest.php
tests/Feature/Api/V1/BookWriteExceptionSafetyTest.php
tests/Feature/Api/V1/BookWriteRequiredInputTest.php
tests/Feature/Api/V1/BookWriteTransactionTest.php
tests/Feature/Api/V1/StoreBookValidationTest.php
tests/Feature/Auth/RegistrationBoundaryTest.php
tests/Feature/BookPublishedDateTest.php
tests/Feature/BookValidationTest.php
tests/Feature/IsbnLookupTest.php
tests/Feature/ReadingPlanValidationTest.php
tests/Feature/ReadingPlanWriteIntegrityTest.php
app/Policies/NotificationPolicy.php
docs/ms17-finalization.md
docs/readme-history.md
```
