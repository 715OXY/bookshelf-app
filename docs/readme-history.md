# 旧READMEの保存記録（2026-12-07整理前）

提出向けREADMEの簡潔化に伴い、従来の設計・環境構築・検証履歴を欠落させないため、旧README本文を以下に保存する。
以下は整理前の履歴であり、現行の構築手順・仕様・検証結果の正本ではない。現行手順は[README](../README.md)、最新の確認範囲は[MS17最終化記録](ms17-finalization.md)を参照する。
旧本文の記録は履歴として保持し、docs内の資料リンクだけを保存先に合わせて補正した。

# Bookshelf

書籍情報の管理・レビュー投稿・お気に入り登録などを行う、
COACHTECHの新模擬案件「Bookshelf」の開発リポジトリです。

## プロジェクト概要

Laravelを用いて、書籍レビューアプリケーションを開発します。
提供された要件シート・Bladeテンプレートと、PMへのヒアリング結果に基づき実装します。

- 開発開始日：2026年10月24日
- 提出期限：2026年12月8日
- 開発方針：LMSのマイルストーンに沿って、基本機能から応用機能へ順次実装

## 主な機能と実装状況

> Issue #67でAPIのPOST・PUT・DELETEへBearer認証を追加した。
> 以下のAPI説明には基本版の仕様・検証履歴を含む。
> Issue #68で登録者を認証会員から設定し、POST・PUTのuser_id指定を拒否する仕様へ変更した。Issue #69で所有者だけが更新・削除できる認可を接続した。
> 書き込みを未認証で利用できる説明は過去段階の仕様。
> [認証記録](ms12-token-authentication.md)・[登録者入力検証記録](ms12-owner-input-verification.md)・[認可検証記録](ms12-api-authorization-verification.md)を参照。Issue #70でAPI244件・全体678件の統合検証を実施。既知の非推奨警告1件は継続管理する。

マイ読書レポートは以下のMS14記録、API等の先行実績は各節の検証履歴を参照する。

| 区分 | 機能 | 状態 |
|---|---|---|
| 認証 | 会員登録・ログイン・ログアウト | 実装済み |
| 書籍管理 | 書籍一覧・詳細表示・登録・編集・削除 | 実装済み |
| ジャンル管理 | ジャンル一覧・詳細表示・登録・編集・削除 | 実装済み |
| レビュー | レビュー投稿・編集・削除・いいね | 実装済み |
| お気に入り | お気に入り登録・解除・一覧表示 | 実装済み |
| ランキング | 書籍ランキング表示 | 実装済み |
| 公開API | 書籍一覧・詳細・登録・更新・削除 | 実装・動作検証済み |
| 応用API | Sanctum認証・所有者認可 | 認証・登録者自動設定・所有者認可を実装し、API244件・全体回帰を検証済み。既知の非推奨警告1件あり |
| マイ読書レポート | 認証会員本人の基本統計・評価分布・高評価書籍TOP5・ジャンル別評価傾向TOP5 | 実装・統合検証済み。詳細・継続確認事項はMS14記録を参照 |
| 応用機能 | Web書籍検索・ISBN検索 | 実装済み。仕様・検証履歴は[書籍管理](book-management.md)を参照 |
| 応用機能 | 読書計画・通知 | 読書計画CRUD・読了・状態絞り込み・所有者認可、本人通知一覧・既読化・未読件数、自動失効・3タイミングのDB通知・日次Schedule・動的Seederを実装済み（ユーザー承認済み採用仕様）。隔離環境でSchedule経由15:00実行、失効・通知・既読化・再実行・再開を統合検証済み。正式20:00の実起動・同日再実行も2026-12-04のユーザー補足報告で確認済み（新規通知・失効0件）。[設計・検証記録](reading-plan.md)を参照 |

各機能の仕様・実装範囲は、要件シートと個別のヒアリング結果に従います。
実装済みの表記は、未確定事項についてのPM承認を意味しません。

## 使用技術

| 用途 | 技術 |
|---|---|
| バックエンド | PHP / Laravel 10 |
| 認証基盤 | Laravel Fortify |
| データベース | MySQL 8.4 |
| フロントエンド | Blade / Tailwind CSS 3 / Alpine.js |
| アセット管理 | Vite |
| 開発環境 | Docker Desktop / Docker Compose / Laravel Sail |
| DB管理 | phpMyAdmin |
| 開発ツール | VSCode / WSL2（Ubuntu） |

実際に確認したバージョンは、後述の「環境構築の作業記録」に記載します。

## MS16：応用機能テストの最新検証結果

2026-12-05 JST、対象Commit `12e3b68aae47f692f0239c3712cd79f8bc08bf06`のユーザー実測結果。

| 項目 | 結果 |
|---|---|
| 全体回帰 | 131クラス・1,313ケース・18,206 assertions。通常成功1,312、既知Sanctum Deprecation付き1、Failure／Error／Skipped各0 |
| Coverage | app全体82ファイル、Line 96.05%（1,558／1,622行）。80%以上の数値目標達成。未実行64行は未実行として評価・管理 |
| Pint | 1.30.4、272ファイルPASS・規約違反0 |

通常回帰とCoverage付き回帰は同一1,313ケースで、合算しない。
今回の測定はPHPUnit直接実行によるJUnit照合・計測用プロセス限定設定を採用した。正式記載の標準方式`sail artisan test --coverage`と同一コマンドの実行記録ではなく、同じSuite・対象・ケースによる数値基準の達成として扱う。既存のSail標準実行・環境構築・Seeder手順は維持する。
AC-01〜04は対象Commitと記録された検証範囲で適合確認済み。参照38セル補正と、2026-12-06のユーザー実Excel再確認・印刷範囲補正・保存後比較により、前回の保存版未検出残件を解消し、内部管理用Excelを確定した。STEP 6の資料検証範囲は完了したが、STEP 7・Git終了処理・最終提出Commit確定は未実施であり、Issue #102・MS16全体の完了を宣言するものではない。
詳細と証跡・既知警告・未検証範囲は[MS16統合検証記録](ms16-integration-verification.md)を参照する。最終提出Commitからの新規clone・README再現はMS17へ引き継ぐ。

## MS15：読書計画・リマインダー通知

Issue #92で本人の読書計画CRUD・状態絞り込み・読了、Issue #93で本人の通知一覧・既読化、
自動失効・期日3日前／当日／3日後のDB通知を実装した。
通知はLaravel標準DatabaseChannelへ同期保存し、書籍・計画の削除後も発行時の内容を保持する。
Issue #94でReadingPlanFactory・動的ReadingPlanSeederとDatabaseSeederへの統合を実装した。

- Issue #93時点のユーザー実測（履歴）：追加Feature 55件／516 assertions成功、全体1,280件（正常成功1,279・既知Sanctum Deprecation 1）／17,153 assertions、Failure・Error 0。PHP構文9ファイル成功、Pint 268ファイル・違反0。開発環境で通知表示・既読化・手動バッチ・同日再実行を確認した。
- Issue #94時点のユーザー実測：新規14ケースを含む対象15件／1,137 assertions成功。全体1,294件（通常成功1,293・既知Sanctum Deprecation 1）／17,575 assertions、Failure・Error 0。PHP構文5ファイル成功、Pint 271ファイル・違反0。
- 2026-12-04、新規隔離環境で公式計画6件・ID 1〜6を再現し、Schedule経由15:00実行、失効1件・通知3件、既読化・他会員認可・同日再実行・期限切れ計画再開を確認した。ブラウザ統合検証は61/61項目PASS（ユーザー実測）。
- 正式Kernelは20:00 JSTのまま。一時的な15:00変更はユーザー承認の隔離環境に限定し、検証後に正式Kernelへ復元・両環境のWorker停止・データ保全を確認した。15時検証終了時点では正式20:00実起動は未確認だった。その後、同日20:00:00 JSTの正式実起動・同日再実行を確認し、新規通知・失効0件、限定保存値保全、終了0・PASSの補足報告を受領した。
- 実際の同時実行試験・PM正式承認・最終提出コミットからのREADME再現性検証は継続確認。当時MS16へ引き継いだ最新カバレッジ測定は、上記対象Commitで96.05%を確認した。今回の未コミット実装を含む隔離検証を、最終提出コミットの新規clone検証とは扱わない。
- 採用仕様・先行Issueの履歴・検証範囲・残作業は[読書計画・通知の記録](reading-plan.md)の14〜16節を参照する。

### バッチの手動実行・Schedule確認・スケジューラ起動

以下はWSLで対象リポジトリのルートへ移動して使用する。
Docker Desktop・Sailの起動と、reading_plans・notificationsのMigration適用を前提とする。
最終提出コミットの新規cloneによるREADME全手順の再現確認は未実施である。

**1. Schedule登録の確認**

```bash
./vendor/bin/sail artisan schedule:list
```

`reading-plans:send-reminders`の毎日20:00（`0 20 * * *`）、Asia/Tokyoの登録を確認する。
このコマンドはバッチを実行せず、登録表示だけで定時起動成功を意味しない。

**2. 日次バッチを手動実行**

```bash
./vendor/bin/sail artisan reading-plans:send-reminders
```

**全会員の読書計画を処理し、期限切れへの更新・通知保存によってDB状態を変更する。**
実行開始時の日本時間の日付で判定し、20:00以外にも実行できる。
未実行日の通知は追送せず、失効の未処理分は処理する。同じ通知先・計画・期日・timingの通知は既読でも再送しない。
開発環境の手動実行・同日再実行は確認済みだが、今回の資料更新で再実行したものではない。

**3. スケジューラを起動**

```bash
./vendor/bin/sail artisan schedule:work
```

開発中は別ターミナルで常駐させ、Ctrl + Cで停止する。Sailとこのプロセスを実行時刻まで稼働させる必要がある。
これは登録確認とは異なり、実行時刻に達した処理を起動する。`schedule:run`はその時点で実行対象の処理を一度判定・起動するもので、登録確認専用ではない。
2026-12-04の隔離環境で起動・稼働と、一時15:00設定によるSchedule実行を確認した。
検証後は20:00へ復元し、Worker停止も確認した（ユーザー実測）。正式リポジトリのKernelは変更していない。

**4. 正式20:00の定時実行と今回の検証範囲**

プロセスの稼働に加え、日本時間20:00に対象コマンドが実行され、状態・通知が期待どおり保存されたことを別途確認する。
最初のSchedule経由実測は、ユーザー承認で隔離環境だけを一時15:00へ変更した結果で、失効1件・3種類の通知生成等を確認した。
登録表示や15:00実行から正式20:00成功を推定せず、別証跡として2026-12-04 20:00:00 JSTの正式実起動を確認した。正式20時は同日先行処理後の再実行で新規通知・失効0件、保存値保全を確認したユーザー報告であり、今回MS16で再実行した結果ではない。[補足詳細](reading-plan.md)の16節を参照する。
Issue #93時点の開発用DBには検証用計画3件・通知2件があるとの報告を受領した。
Issue #94の初期投入には独立した新規DBを使用した。検証後の最終保全では、既存開発DBのusers・booksの件数、reading_plans・notificationsの件数と全保存値ハッシュが比較基準と一致した。
全テーブルの全保存値照合ではない。既存データを無断で削除・初期化しない。

## MS14：マイ読書レポート・統合検証

認証会員本人の全レビューから4統計を集計し、`/reports`で表示する。
レビュー・書籍・所属ジャンルの最新情報を再取得して反映する。

- PHPUnit全体回帰：978ケース、977 passed・既知deprecated 1件、14401 assertions、失敗・エラー0。
- Laravel Pint：241 files、規約違反0件（--test、自動整形なし）。
- PCブラウザ統合検証：14/14 PASS、ブラウザ関連工程全体：52/52 PASS。追加確認7/7 PASSでBV09の再照合を完了し、CSS・JavaScriptのHTTP 200も確認済み。追加項目は重複加算しない。
- 上記はユーザー共有の確定検証記録。Assertionsは乱数生成等により次回も同数になる保証ではない。
- 既知警告はSanctumの暗黙的Nullable宣言。H098の既存DBへのSeeder再適用範囲、新規取得環境のREADME再現確認は継続管理する。

仕様、応用Seeder、検証範囲・未検証条件は
[マイ読書レポート設計・検証記録](reading-report.md#29-issue-87応用seeder統合検証資料更新step-08)を参照する。

## MS11：統合検証・資料更新

2026年11月24日、Issue #62でH070に合わせてランキングの
第2ソートを登録日時降順へ是正し、統合回帰検証を実施した。

- 全体625件：624件PASS、既知の非推奨警告1件、7176 assertions。
- 行カバレッジ93.94%（1070/1139行）、全体Pint208ファイルPASS。
- 基本7テーブルとMigration・Model・テーブル仕様書を照合。
- 開発担当者が既存画面・導線を確認し、問題なしと報告。
- Issue #61の型宣言・PHPDoc・Collection改善を含む状態で検証。
- 応用機能のバックエンド、新規環境でのREADME再現検証は未完了。

最新PM回答、未回答事項、検証範囲と後続作業は
[MS11統合検証記録](ms11-integration-verification.md)を参照する。
以下のMS10記録は当時の検証履歴である。

## MS10時点の開発・検証記録（履歴）

更新日：2026年11月20日

マイルストーン10の基本機能について、
最終統合回帰検証を実施した。

- MS1〜MS9の基本機能を実装済み。
- 公開APIの基本要件AP01〜AP05を実装・検証済み。
- 基本機能の最終自動検証は624件を実行。
- PASS表示623件、非推奨警告を伴うテスト1件。
- 失敗・スキップ・未完了0件。
- 応用機能は未実装。

### 基本機能の最終品質指標

| 項目 | 実測値 |
|---|---:|
| Unit Test | 23件 |
| Feature Test | 601件 |
| 全体テスト | 624件 |
| Assertions | 7175 |
| 行カバレッジ | 93.94% |
| メソッドカバレッジ | 90.07% |
| クラスカバレッジ | 78.57% |
| Laravel Pint | 208ファイルPASS |
| N+1比較検証 | 11ケースで増加なし |
| 障害注入テスト | 16件成功 |

基本機能の行カバレッジ60%超の目標を達成した。

詳細は[MS10最終統合検証記録](ms10-final-verification.md)、
[基本機能テスト要件対応表](ms10-test-matrix.md)を参照する。

上記はIssue #56のコミット前に計測した結果である。
最終コミット・PR・要件シートへの反映は別途管理する。

PM確認事項、応用機能、実際の並行競合試験、
大規模負荷試験は今回の検証完了範囲と区別する。

新規取得環境でのREADME手順の再現検証は未実施である。

## MS11：応用フェーズ用Bladeテンプレート

2026年11月21日、Issue #60でAdvanced版の
Bladeテンプレートを導入し、既存機能との互換性を調整した。

- 提供元：`coachtech-prepared-file/Preparedblade-mockcase-BookShelf`
- 提供ブランチ：`advanced`
- 提供コミット：`a9c6967`
- 新規Blade：5ファイル
- 変更：既存Blade 7ファイル、BookController 1ファイル
- 未実装の応用機能は、利用可能になるまで表示を制御
- 全自動テスト：623件PASS、Deprecated 1件、失敗0件
- 行カバレッジ表示値：93.9%

応用機能のバックエンド処理は未実装。
暫定的な表示制御、未解決事項、後続の実装条件は
[MS11 Advanced版Blade導入・引継ぎ記録](ms11-advanced-blade-handover.md)
を参照する。

## 設定情報の取り扱い

- `.env`はGit管理せず、設定項目は`.env.example`で共有します。
- `APP_KEY`は各開発環境で生成します。
- 個人用のパスワード・APIキー・トークンはコミットしません。
- READMEに記載したDB接続情報は、ローカル開発用の設定例です。

## 仕様・変更の管理

実装は、Bookshelfの最新公式要件と、本案件に対するPMの明示回答を根拠とします。

仕様や構成を変更する場合は、理由・根拠・影響・反映先を記録します。
未確定の詳細は実装案として扱い、機能ごとに実装・テスト・設計書の整合を確認します。

特に、入力条件・バリデーションメッセージ・フラッシュメッセージを、
各機能の動作と併せて確認します。

## 新規取得時の環境構築手順

以下はmainへの環境構築ブランチ反映後に使用する手順です。
新規取得環境での一連の実行検証は未実施です。

### 1. 前提条件

- Docker Desktopが起動していること
- 作業用UbuntuでWSL integrationが有効であること
- WSL2のBashターミナルで実行すること
- ホスト側の80・3306・5173・8080番ポートが使用可能であること

### 2. リポジトリを取得する

```bash
mkdir -p ~/projects
cd ~/projects
git clone https://github.com/715OXY/bookshelf-app.git
cd bookshelf-app
```

既存の作業フォルダーがある場合は、別の場所へ取得する。

### 3. 環境変数を設定する

```bash
cp .env.example .env
id -u
id -g
```

.envのWWWUSERにはid -u、WWWGROUPにはid -gの結果を設定する。
DB接続情報は後述の「DB設定」を参照する。

### 4. PHP依存パッケージを導入する

シート4指定の作成用イメージを使用する。
当局回答に基づく作成用環境と、アプリ実行用環境は区別する。

```bash
docker pull laravelsail/php82-composer:latest

docker run --rm -u "$(id -u):$(id -g)" \
  -v "$(pwd):/var/www/html" \
  -w /var/www/html \
  -e COMPOSER_CACHE_DIR=/tmp/composer_cache \
  laravelsail/php82-composer:latest \
  composer install
```

composer.lockに記録された依存関係を使用するため、
新規取得時にcreate-projectやcomposer updateは実行しない。

### 5. コンテナをビルド・起動する

```bash
docker compose config --quiet
docker compose build --pull --no-cache laravel.test
./vendor/bin/sail up -d
./vendor/bin/sail ps
./vendor/bin/sail php -v
./vendor/bin/sail composer check-platform-reqs
```

アプリ実行用PHPが、当局通知の修正版8.5.12以上であることを確認する。
ビルド元の配布状況によって実際のパッチ番号は変わる。

### 6. アプリケーションキー・DBを初期設定する

```bash
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan config:clear
./vendor/bin/sail artisan migrate --seed
./vendor/bin/sail artisan migrate:status
```

key:generateは新規環境の初期設定時に実行する。
DatabaseSeederから指定の初期データ（応用Seederを含む）を投入する。
初回投入は空のアプリケーションDBを前提とする。
既存データがある場合は、以下の「基本DB・初期データ」を確認してから実行する。

### 7. フロントエンドをセットアップする

```bash
./vendor/bin/sail npm ci
./vendor/bin/sail npm run build
```

package-lock.jsonの依存関係を使用する。
esbuildのスクリプト許可はpackage.jsonに記録済み。

提供リソースはリポジトリに含まれるため、新規取得時の再移入は不要。
MS11でAdvanced版を導入済み。未実装機能には暫定的な表示制御がある。

### 8. 開発を開始する

別のターミナルで以下を実行し、開発中は起動を維持する。

```bash
./vendor/bin/sail npm run dev
```

起動・停止方法と接続先は、後述の作業記録を参照する。

## 環境構築の作業記録

確認日：2026-11-05

### 開発環境

- Windows / WSL2（Ubuntu 24.04）
- Docker Desktop / Docker Compose / Laravel Sail
- Laravel：10.50.4
- アプリ実行用PHP：8.5.12
- MySQL：8.4.11
- Node.js：24.22.2
- npm：12.2.2
- Vite：7.3.7
- laravel-vite-plugin：2.1.0
- Tailwind CSS：3系

### 環境構築時の対応

要件シート「シート4：環境構築手順」を基本として構築した。

- 作成用PHP・Composerの問題は、当局回答に従って対応した。
  回答原文・適用設定の詳細はヒアリング記録を参照する。
- アプリ実行用PHPは、当初8.5.11だったため、
  キャッシュを使用せず再ビルドし、8.5.12へ更新した。
- npm監査の指摘に対応するため、Viteを5系から7.3系へ、
  laravel-vite-pluginを1系から2.1系へ更新した。
- esbuild@0.28.2のインストールスクリプトを個別に許可した。
- 更新後のnpm auditは脆弱性0件。
  Composer側で通知された脆弱性とは別の確認結果である。

### 提供リソース

- リポジトリ：
  https://github.com/coachtech-prepared-file/Preparedblade-mockcase-BookShelf
- ブランチ：basic
- コミット：c3418c25a4d81a63b8e2c555d20562b283d75255

resources配下へ移入後、npm run buildの成功を確認した。

### 起動・停止

プロジェクトのルートで実行する。

```bash
# コンテナ起動
./vendor/bin/sail up -d

# 状態確認
./vendor/bin/sail ps

# Vite起動（別ターミナルで実行し、開発中は起動を維持する）
./vendor/bin/sail npm run dev
```

停止時はViteのターミナルでCtrl+Cを押し、次を実行する。

```bash
./vendor/bin/sail down
```

DBデータを保持する通常の停止では、downに-vを付けない。

### 接続先

- アプリ：http://localhost
- Vite：http://localhost:5173
- phpMyAdmin：http://localhost:8080
- 認証画面`/login`・`/register`
- トップページ（書籍一覧）：http://localhost/
- 公開API：http://localhost/api/v1/books

基本版の認証画面・業務画面・公開APIを実装済み。

### DB設定

ローカル開発用の設定例：

```dotenv
DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=laravel
DB_USERNAME=sail
DB_PASSWORD=password
```

WWWUSER・WWWGROUPには、WSLでid -u・id -gを実行した値を設定する。
今回の環境では、どちらも1000。

.envはGit管理せず、APP_KEYは各環境で生成する。
APP_KEY生成と設定キャッシュのクリアは実施済み。

### DB・再起動の確認結果（2026-11-05時点の履歴）

- Laravel経由でDB「laravel」へ接続成功。
- MySQLサーバー版は8.4.11。
- phpMyAdminで以下の5テーブルを確認：
  users / password_reset_tokens / failed_jobs /
  personal_access_tokens / migrations
- migrate --seedは成功。現時点のDatabaseSeederは空で、
  初期データの投入は行っていない。
- 標準Migration4本はすべてRan。
- コンテナ停止・再起動後もDB接続とMigrationの保持を確認。
- Viteの再起動も成功。

上記は環境構築時点の記録。
その後、2FAの3列を追加・照合し、基本業務テーブルとSeederを実装した。
現在の確認結果は「基本DB・初期データ」を参照する。
新規取得環境での構築手順の検証は未実施。

## 日本語化・フロントエンド基盤

- アプリ名をBookshelfに設定。
- config/app.phpのlocaleをjaに設定。
- シート4の指定に従い、lang/ja配下へ以下を手動配置：
  - auth.php：認証メッセージ
  - validation.php：共通バリデーションメッセージ・項目名
  - pagination.php：ページ送り
- laravel-lang/*系パッケージは導入していない。
- Basic提供リソースのAlpine.js・Tailwind初期化を確認。

### 確認結果

- 日本語ロケールと認証メッセージの取得成功。
- required・email・max・confirmedについて、
  エラーキー・日本語項目名・メッセージ・文字数の置換を確認。
- ページ送りの翻訳取得成功。
- Bladeコンパイルとフロントエンドビルド成功。

### 後続で確認する事項

- 現在のバリデーション文言は実装案。
  各機能の入力ルール・PM回答と照合し、必要な翻訳を追加する。
- 認証画面のエラー表示・入力保持・画面動作については、
  後述の認証機能と認証仕様・検証記録を参照する。
- auth.throttleの翻訳キーの存在は、試行回数制限の有効化を意味しない。
  認証実装ではH019「試行回数制限は必要ありません。」を反映する。

## 認証機能

Laravel Fortify 1.36.2を使用し、会員登録・ログイン・ログアウトを実装した。
入力検証はアプリ側のFormRequestへ分離している。

- 登録成功後：自動ログインして `/` へ遷移
- ログイン成功後：安全な元の認証必須GET画面へ復帰。
  有効な戻り先がない場合は `/` へ遷移
- ログアウト後：セッションを無効化し `/login` へ遷移
- 認証済みでログイン・登録へアクセスした場合：`/` へ遷移
- ログイン試行回数制限：H019に従い設けない
- 2FA：基本版の指定3列をNULL許容で保持し、機能は無効
- 現在の `/` は書籍一覧画面

入力条件・文言の実装案と確認状況は、
[認証仕様・検証記録](authentication.md)を参照。

### テスト

テスト用DBは `testing`、開発用DBは `laravel`。
テスト起動時に環境と実際の接続先を確認している。
DBを使用する認証テストでは、testing内のテーブルを再構築する。

```bash
./vendor/bin/sail test
```

2026-11-06の認証実装時点の確認結果（DB実装テスト追加前）：

- 全63テスト・486アサーション成功
- 登録・ログイン・ログアウト・入力保持・日本語エラーを確認
- 境界値・不正な型・重複時のDB不変を確認
- 安全な元URLへの復帰・クエリ保持・不適切な戻り先の除外を確認
- CSRF検証を有効にしたテストで、不備時の419と状態不変を確認
- Laravel Pintによる対象コードの整形を実施

PHP 8.5で非推奨となるPDO定数は、config/database.phpで
PHPバージョンに応じた定数を使用するよう変更した。

## 基本DB・初期データ

### 実装・検証状況

以下の2026-11-06の投入件数・書籍登録者は基本版の履歴。
現在の応用Seeder仕様と再適用時の注意は後述の「初期データの投入」を参照する。

- 基本業務テーブル：books / genres / reviews / book_genres / favorites / review_likes
- users・2FA列を含む基本7テーブルを、テーブル仕様書・ER図と照合済み。
- 現行の構成は[基本DB設計・ER図](database-design.md)を参照する。
- Model・Factory・双方向リレーションを実装済み。
- 複数レビュー、自己いいね、中間テーブルの重複禁止、評価CHECK、削除時動作の対象テストが成功。
- 全Seederをテスト用DBへ投入し、指定値・件数・関連・パスワードのハッシュを確認済み。
- 2026-11-06：全76テスト・1017アサーション成功。
- 2026-11-06：許可を得て認証確認ユーザー1件を削除し、開発用DB `laravel` への指定データ投入を実施済み。
- 投入後件数：ユーザー5、ジャンル10、書籍11、レビュー32、書籍ジャンル紐付け16、お気に入り19、レビューいいね48。
- 全書籍の登録者が山田太郎であることを確認。投入後の全テストも76件・1017アサーション成功。
- 新規取得環境でのREADME全手順の再現検証は未実施。

### 基本DBのER図

```mermaid
erDiagram
    users ||--o{ books : registers
    users ||--o{ reviews : posts
    books ||--o{ reviews : receives
    books ||--o{ book_genres : has
    genres ||--o{ book_genres : classifies
    users ||--o{ favorites : registers
    books ||--o{ favorites : receives
    users ||--o{ review_likes : registers
    reviews ||--o{ review_likes : receives

    users {
        bigint id PK
        string email UK
    }

    books {
        bigint id PK
        bigint user_id FK
        string isbn UK
        date published_date
    }

    genres {
        bigint id PK
        string name UK
    }

    reviews {
        bigint id PK
        bigint user_id FK
        bigint book_id FK
        tinyint rating
        text comment
    }

    book_genres {
        bigint id PK
        bigint book_id FK
        bigint genre_id FK
    }

    favorites {
        bigint id PK
        bigint user_id FK
        bigint book_id FK
    }

    review_likes {
        bigint id PK
        bigint user_id FK
        bigint review_id FK
    }
```

外部キー・削除時動作・主要制約の詳細は、
[基本DB設計・ER図](database-design.md)を参照する。

### 初期データの投入

空のアプリケーションDBへ、Migrationと初期データを投入する。
既存データのあるDBでは、先に内容を確認する。

```bash
./vendor/bin/sail artisan migrate --seed
```

Migration適用済みで、ユーザー・業務データが空の場合は次を使用する。

```bash
./vendor/bin/sail artisan db:seed
```

呼び出し順：User → Genre → Book → Review → Favorite → ReviewLike → ReadingPlan。

| 対象 | 初回投入内容 |
|---|---|
| ユーザー | 指定5人。共通パスワードはローカル確認用の `password` |
| ジャンル | 指定10件 |
| 書籍 | 固定11冊。新規書籍の登録者は会員からランダム選択。その他の指定属性・ジャンルは基本版を維持 |
| レビュー | 各書籍2〜4件、合計22〜44件。書籍内で異なる投稿者をランダム選択し、評価1〜5と対応する指定コメントを生成 |
| お気に入り | 各ユーザー3〜5冊 |
| レビューいいね | 各レビュー0〜3人。Seederでは投稿者本人を除外 |
| 読書計画 | 次の公式6件を実行日の日本時間に合わせて生成。通知は生成しない |

#### 読書計画の公式初期データ

Seeder実行日の日本時間の基準日をDとし、期日を動的に生成する。

| ID | 所有者 | 書籍 | 相対期日 | 状態 |
|---:|---|---|---|---|
| 1 | 山田太郎 | 吾輩は猫である | D+3 | in_progress |
| 2 | 山田太郎 | 人を動かす | D | in_progress |
| 3 | 山田太郎 | リーダブルコード | D-3 | in_progress |
| 4 | 山田太郎 | 7つの習慣 | D+7 | in_progress |
| 5 | 山田太郎 | 坊っちゃん | D-10 | completed |
| 6 | 鈴木花子 | サピエンス全史 | D+5 | in_progress |

全6件で異なる書籍を使用する。ID 5の読了日時はD-5日のJST 00:00で、UTC保存・JST表示とする。
ID 3はバッチ実行前には進行中であり、失効・3日後通知の確認に使用する。ID 6は所有者認可の確認に使用できる。
直後の通知は0件。ID 1〜6は新規スキーマでの再現を前提とし、固定IDを指定したり採番をリセットしたりしない。
書籍はISBNで特定し、書名完全一致を必須としない。詳細は[読書計画記録](reading-plan.md)の15節を参照する。

#### 再実行時の注意

- 初期空DBへの投入を前提とする。登録者・投稿者・評価の偏りを許容し、全会員・全評価の出現や均等分布は保証しない。
- ReviewSeederは `create` を使うため、会員5人・書籍11冊の条件下で再実行するとレビューが22〜44件追加され得る。
- User・Genre・Bookの `firstOrCreate` は、既存レコードの値を更新しない。
- Bookのジャンルは既存書籍でも `sync` で同期され、関連が変更され得る。
- お気に入り・いいねの `syncWithoutDetaching` は、既存の関連を削除しない。
- ReviewSeeder・FavoriteSeederは、ユーザー5人・書籍11冊であることを確認してから処理する。
- ReadingPlanSeederは既存計画があれば書込み前に停止し、6件登録はトランザクションで保護する。
- DatabaseSeeder全体は非冪等・非原子的であり、再実行時には先行Seederの変更が確定してから停止する可能性がある。既存DBへの再適用範囲はPM確認事項H098として未解消で、既存開発DBへの応用Seeder再適用は未実施。
- 空テーブルでも過去の削除・保存失敗等により採番が1から始まらない場合がある。エラー時は部分適用状態・履歴を確認し、安易に再実行・DB初期化しない。
- 既存データを更新する通常手順として再投入しない。認証確認ユーザー等があれば事前条件を満たさない場合があるため、内容・目的・適用範囲を確認する。
- アプリでは同一書籍への複数レビューと自己いいねを許可する。
- 出版日はIssue #79のMigrationでNULL許可。基本版のNOT NULLは過去の仕様。
- 評価別コメントの全候補・実装と検証の詳細は[読書レポート記録](reading-report.md#29-2-応用seederの実装と初回投入)を参照する。

### DB関連テスト

テストは専用のMySQLデータベース `testing` を使用する。
`RefreshDatabase`・`DatabaseMigrations`を使うテストではテーブルが再構築されるため、
`testing` へ保持が必要なデータを置かない。
新しいMySQL環境では、`testing` の存在と接続ユーザーの権限を確認する。

```bash
./vendor/bin/sail artisan test --filter='DatabaseConnectionTest|ModelRelationsTest|DatabaseConstraintsTest|DatabaseSeederTest'
```

全テスト：

```bash
./vendor/bin/sail artisan test
```

## 公開API

### 基本仕様

ベースURL：`http://localhost/api/v1`

現在の応用版ではGETの一覧・詳細を公開し、
POST・PUT・DELETEにSanctumのBearerトークン認証を要求する。
登録者は認証会員から設定し、更新・削除は書籍所有者だけに許可する。
WebセッションだけではAPIへ書き込めない。

基本版（MS9）の未認証CRUDは過去段階の仕様である。

| Method | Endpoint | 内容 | 成功時 |
|---|---|---|---|
| GET | `/books` | 書籍一覧取得 | 200 |
| GET | `/books/{book}` | 書籍詳細取得 | 200 |
| POST | `/books` | 書籍登録 | 201 |
| PUT | `/books/{book}` | 書籍更新 | 200 |
| DELETE | `/books/{book}` | 書籍削除 | 204 |

### 一覧取得の検索条件

| パラメーター | 内容 |
|---|---|
| keyword | タイトル・著者・ISBNの部分一致検索 |
| genre_id | ジャンルIDによる絞り込み |
| page | ページ番号。既定値1、上限2147483647 |
| per_page | 1ページの件数。既定値20、上限100 |

- キーワードとジャンルの条件は組み合わせて指定できる。
- 書籍は作成日時降順、同日時の場合はID降順で取得する。
- 最終ページを超えた場合は空配列を返す。
- 一覧レスポンスはdata・links・metaを含む。
- 各書籍のジャンル・平均評価・レビュー件数を返す。
- 詳細レスポンスにはレビューと投稿者名等も含む。

### 登録・更新の入力仕様

| 項目 | POST | PUT | 入力条件 |
|---|---|---|---|
| user_id | 指定不可 | 指定不可 | NULL・空文字・空配列を含め、指定自体を拒否 |
| title | 必須 | 必須 | 255文字以下 |
| author | 必須 | 必須 | 255文字以下 |
| isbn | 必須 | 必須 | 半角数字13桁、一意 |
| published_date | 任意・NULL許可。省略時NULL | 任意・NULL許可。省略時は既存値保持 | 値がある場合は実在するYYYY-MM-DD形式の日付文字列 |
| description | 任意 | 任意 | 10000文字以下 |
| image_url | 任意 | 任意 | URL形式、2048文字以下 |
| genres | 必須 | 必須 | 存在するジャンルIDの配列、1件以上、重複不可 |

- 更新時のISBN重複判定では対象書籍自身を除外する。
- 出版日はPOSTで省略・null・空文字・空白ならNULLを保存し、PUTで省略した場合は既存値（NULLを含む）を保持する。PUTで明示したnull・空文字・空白はNULLへ変更する。
- 出版日の不正な型・形式・実在しない日付は422で拒否する。未登録の出版日は一覧・詳細・登録更新のJSON応答でnullを返す。
- description・image_urlは従来どおり、PUTで省略するとNULLで更新する。
- 出版日任意化はIssue #79の採用仕様。PUT省略時保持はユーザー承認済み設計であり、H090のPM最終確認事項と区別する。[API設計](api-design.md#issue-79出版日の任意入力null応答2026-11-26)・[当局への確認状況](ms13-integration-verification.md#当局への確認状況)を参照する。
- 書籍とジャンルの保存はトランザクション内で行う。
- 書籍削除時は関連レビュー・いいね・お気に入り・ジャンル紐付けを削除する。
- レビューがない書籍の平均評価はnull、レビュー件数は0となる。

### APIの利用例

一覧取得：

```bash
curl -i 'http://localhost/api/v1/books'
```

検索・ページネーション：

```bash
curl -i 'http://localhost/api/v1/books?keyword=PHP&genre_id=1&page=1&per_page=5'
```

詳細取得：

```bash
curl -i 'http://localhost/api/v1/books/1'
```

書籍登録時のJSONリクエスト例：

```json
{
    "title": "API検証用書籍",
    "author": "検証用著者",
    "isbn": "9780000000047",
    "published_date": "2026-11-19",
    "description": "検証用データ",
    "image_url": null,
    "genres": [1, 3]
}
```

書き込みではAuthorizationヘッダーにBearerトークンを設定する。
POST・PUTでJSONを送信する場合はContent-Typeをapplication/jsonとする。
POST・PUTともuser_idを送信しない。登録者は認証会員から自動設定される。

    Authorization: Bearer <発行したトークン>

トークンの実値をGit・共有ログ・検証資料へ記載しない。
再現可能な検証用トークンの発行・失効方法は
[認証検証記録](ms12-token-authentication.md)を参照する。

書き込み操作を試す場合は、開発用DBであることを確認し、
検証用会員のトークン・実在するジャンルID・未使用のISBNを使用する。
既存データを無断で更新・削除しない。

### エラー応答

| HTTP Status | 内容 |
|---|---|
| 401 | 書き込みのBearerトークンがない・無効・失効済み・期限切れ |
| 403 | 書籍所有者以外による更新・削除 |
| 404 | 対象書籍またはAPIが存在しない |
| 405 | 許可されていないHTTPメソッド |
| 422 | 入力検証エラー |
| 429 | リクエスト回数の上限超過 |
| 500 | 予期しない内部エラー |

入力検証エラーの例：

```json
{
    "message": "入力内容に誤りがあります。",
    "errors": {
        "title": [
            "タイトルは必須です。"
        ]
    }
}
```

- APIの対象エラーはAcceptヘッダーを明示しない場合もJSONで返す。
- リクエスト回数制限は原則60回/分。
- 削除成功時の204レスポンスには本文を含めない。
- 書き込みは認証を先に確認し、未認証なら対象の有無にかかわらず401となる。
- 有効な認証情報で対象不存在なら404、非所有者なら入力不備より先に403となる。
- 所有者の入力不備は422となり、拒否時は書籍・関連データを変更しない。

上記の詳細仕様には開発側の実装案を含む。
PM確認事項と例外処理の保証範囲についてはAPI詳細設計を参照する。

### テストの実行

開発用DBではなく、専用のMySQLデータベースtestingを使用する。

```bash
./vendor/bin/sail artisan test tests/Feature/DatabaseConnectionTest.php
./vendor/bin/sail artisan test tests/Feature/Api/V1
./vendor/bin/sail artisan test
./vendor/bin/sail bin pint --test tests/Feature/Api/V1
```

2026年11月25日のIssue #70統合検証結果：

- API：244件・2958 assertions成功。
- 全体：678件・7738 assertions。失敗・エラーなし、非推奨警告1件。
- 全体Pint：211ファイル成功。
- 行カバレッジ：94.36%（1070/1134）。
- 現在実装済みの範囲の結果であり、未実装の応用機能の検証完了ではない。

以下は2026年11月19日のIssue #46検証履歴：

| 対象 | テスト件数 | assertions |
|---|---:|---:|
| MS8までの既存テスト | 284 | 2937 |
| MS9公開APIテスト | 159 | 2012 |
| 全体回帰テスト | 443 | 4949 |
| うちIssue #46追加分 | 45 | 624 |

- 最終HTTP疎通検証：19件成功。
- 一覧取得：書籍1件・10件ともにSELECT文3回。
- 詳細取得：レビュー1件・10件ともにSELECT文6回。
- 最大ページ番号指定時：件数取得SQLのみ。
- HTTP検証前後：関連7テーブルの件数とSHA-256が一致。

検証結果は基準コミットにIssue #46の追加テスト4ファイルを
加えた時点のもの。最終コミットIDはPR本文に記録する。

上記はIssue #46の検証時点の履歴である。
その後、MS10でコードカバレッジを計測した。

大規模負荷試験、実際の並行競合試験、
新規取得環境での再現検証は引き続き未実施。

## 設計・検証資料

- [MS16応用機能・統合検証記録](ms16-integration-verification.md)
- [マイ読書レポート設計・検証記録](reading-report.md)
- [読書計画・通知の採用仕様・検証記録](reading-plan.md)

- [認証仕様・検証記録](authentication.md)
- [書籍管理](book-management.md)
- [レビュー入力検証](review-validation.md)
- [MS6検証記録](ms6-verification.md)
- [ジャンル管理](genre-management.md)
- [MS8統合検証記録](ms8-verification.md)
- [公開API詳細設計](api-design.md)
- [MS12 API認証・統合検証記録](ms12-integration-verification.md)
- [MS9統合検証記録](ms9-verification.md)
- [基本DB設計・ER図](database-design.md)
- [MS10テスト環境・基準検証記録](ms10-test-environment.md)
- [MS10モデル・DB関連検証記録](ms10-model-verification.md)
- [MS10基本機能Feature Test検証記録](ms10-feature-verification.md)
- [MS10基本機能テスト要件対応表](ms10-test-matrix.md)
- [MS10最終統合検証記録](ms10-final-verification.md)
