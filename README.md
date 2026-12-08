# Bookshelf

書籍の管理・検索、レビュー、お気に入り、ランキング、マイ読書レポート、読書計画・通知を利用できる書籍レビューアプリケーションです。

## 使用技術

- PHP 8.5（確認済み8.5.12、実行環境は修正版8.5.12以上）
- Laravel 10.50.4 / Fortify 1.36.2 / Sanctum 3.3.3
- MySQL 8.4
- Blade / Tailwind CSS 3 / Alpine.js / Vite 7
- Docker Desktop / Docker Compose v2 / Laravel Sail 1.69
- Node.js 24（Sail同梱）/ PHPUnit 10 / Laravel Pint

依存関係はcomposer.lock・package-lock.jsonを使用します。

## 環境構築

新規取得したリポジトリ・空のDB向けの手順です。WindowsではWSL2（Ubuntu）のBashで実行し、Docker DesktopのWSL連携を有効にしてください。GitとDockerが必要です。ホスト側のPHP・Composer・Node.jsは不要です。

既存環境がある場合は、保存先・Composeプロジェクト名・公開ポートを分離してください。標準ポートは80・3306・5173・8080です。既存DBに初期Seederを再適用したり、DBボリュームを削除したりしないでください。

### 1. リポジトリの取得・設定

```bash
git clone https://github.com/715OXY/bookshelf-app.git
cd bookshelf-app
cp .env.example .env
id -u
id -g
```

.envのWWWUSER・WWWGROUPを、表示されたUID・GIDに合わせます。DB設定は次の例に合わせ、APP_URLは利用するアプリURLを指定してください。.envはGit管理しません。

```dotenv
DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=laravel
DB_USERNAME=sail
DB_PASSWORD=password
```

ポートが競合する場合は、.envのAPP_PORT・FORWARD_DB_PORT・VITE_PORT・FORWARD_PHPMYADMIN_PORTを変更します。

### 2. Composer依存の導入

vendorがない初回は、既存の構築方式であるComposer用Dockerイメージから依存関係を導入します。これは後で起動するPHP 8.5アプリ用コンテナとは別の作成用環境です。

```bash
docker run --rm \
  -u "$(id -u):$(id -g)" \
  -v "$(pwd):/var/www/html" \
  -w /var/www/html \
  -e COMPOSER_CACHE_DIR=/tmp/composer_cache \
  laravelsail/php82-composer:latest \
  composer install --no-interaction --prefer-dist
```

composer updateやcreate-projectは使用しません。以下のSailコマンドは、この手順でvendorを生成してから実行します。

### 3. Sailのビルド・起動

```bash
docker compose build --pull --no-cache laravel.test
./vendor/bin/sail up -d --wait
./vendor/bin/sail php -v
./vendor/bin/sail composer check-platform-reqs
```

実行用PHPが8.5.12以上であることを確認します。MySQLの初回起動時には、開発DBのlaravelとテスト専用DBのtestingが作成されます。

### 4. キー生成・初期データ投入

次は新規環境の初回だけ実行します。初期Seeder全体は再実行を前提としていません。途中失敗時も、原因・部分投入状態を確認してから対応してください。

```bash
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan config:clear
./vendor/bin/sail artisan migrate --seed
```

会員5人・ジャンル10件・書籍11冊、レビュー・お気に入り・いいね、実行日を基準とした読書計画6件を生成します。通知はバッチ実行時に作成されます。初期データの詳細は[読書計画・通知](docs/reading-plan.md)を参照してください。

### 5. フロントエンドのビルド

```bash
./vendor/bin/sail npm ci
./vendor/bin/sail npm run build
```

ビルド後、[書籍一覧](http://localhost/)へアクセスします。開発中に自動更新する場合だけ、別ターミナルで次を起動します。

```bash
./vendor/bin/sail npm run dev
```

終了時は開発サーバーをCtrl+Cで停止し、コンテナを次で停止します。DBを保持するため-vは付けません。

```bash
./vendor/bin/sail down
```

## テスト実行

通常のDB設定はlaravel、テスト専用DBはtestingです。phpunit.xmlの強制設定と起動時ガードがtestingへの実接続を確認します。最初の接続確認が失敗した場合は、後続のテストを実行しないでください。テストはtesting内のテーブルを再構築します。

```bash
./vendor/bin/sail artisan test --filter=DatabaseConnectionTest
```

接続確認成功後に実行します。

```bash
./vendor/bin/sail artisan test
./vendor/bin/sail pint --test
```

Coverageの測定方法と既知のSanctum Deprecationは[最終検証記録](docs/ms17-finalization.md)を参照してください。

## テーブル仕様

[DB設計](docs/database-design.md)に現行のテーブル構成・制約を記載しています。出版日はDB上NULL許可ですが、Web/APIの登録・更新では必須です。既存NULLデータの表示・API読取は維持しています。

## ER図

[業務9テーブルの現行ER図](docs/database-design.md#2-er図)を参照してください。会員・書籍・ジャンル・レビュー・書籍ジャンル・お気に入り・レビューいいね・読書計画・通知を掲載しています。通知先は物理FKを持たない論理関連です。

## APIエンドポイント一覧（応用）

| Method | URI | 内容 | 認証・認可 |
|---|---|---|---|
| GET | /api/v1/books | 一覧・検索 | 不要 |
| GET | /api/v1/books/{book} | 詳細 | 不要 |
| POST | /api/v1/books | 登録 | Sanctum Bearer |
| PUT | /api/v1/books/{book} | 更新 | Sanctum Bearer・登録者本人 |
| DELETE | /api/v1/books/{book} | 削除 | Sanctum Bearer・登録者本人 |
| GET | /books/isbn/{isbn} | ISBN検索 | Webセッション・書籍登録権限 |

単一エラーはerror、項目別422はmessage＋errorsを返します。詳細な入力条件・応答・認証補助ルートは[API設計](docs/api-design.md)を参照してください。

### トークンの利用

新規環境で書込みAPIを確認する場合は、Tinkerで初期会員のトークンを発行します。

```bash
./vendor/bin/sail artisan tinker
```

```php
$issued = App\Models\User::where('email', 'yamada@example.com')->firstOrFail()->createToken('local-check', ['*'], now()->addHour());
$issued->plainTextToken;
```

取得値をAuthorization: Bearerヘッダーに設定します。Webログインだけでは書込みAPIを利用できません。確認後は同じTinkerで次を実行して失効させます。実トークンをGit・共有ログへ記載しないでください。

```php
$issued->accessToken->delete();
```

### ISBN検索・Google Books API

利用者がGoogle Books APIを利用可能なキーを用意し、.envへGOOGLE_BOOKS_API_KEYを追加してください。設定変更後はSail経由でartisan config:clearを実行します。

キー未設定でもアプリ全体は起動できますが、ISBN検索は外部送信せず503を返します。書籍の手入力登録・編集は利用できます。ログイン後、登録・編集画面のISBN検索から利用します。検索自体はDBへ保存せず、出版日を取得できなかった場合は入力欄を確認して補完してから登録してください。

### 読書計画・通知

ログイン後に読書計画の登録・期日変更・読了・削除、本人の通知一覧・既読化を利用できます。通知はアプリ内DB通知であり、メールや常駐キューワーカーは不要です。

別ターミナルでスケジューラを起動すると、毎日20:00（Asia/Tokyo）に失効処理と期日3日前・当日・3日後の通知処理を行います。コンテナとプロセスを実行時刻まで稼働させます。

```bash
./vendor/bin/sail artisan schedule:list
./vendor/bin/sail artisan schedule:work
```

schedule:listは登録確認だけです。schedule:workはCtrl+Cで停止します。新規確認環境でバッチを直ちに動かす場合は、次を実行します。全会員の計画状態・通知が更新されます。

```bash
./vendor/bin/sail artisan reading-plans:send-reminders
```

## ログイン情報

ローカル確認用初期会員です。共通パスワードはpasswordです。

| 氏名 | メールアドレス |
|---|---|
| 山田太郎 | yamada@example.com |
| 鈴木花子 | suzuki@example.com |
| 田中一郎 | tanaka@example.com |
| 佐藤美咲 | sato@example.com |
| 高橋健太 | takahashi@example.com |

## URL

- アプリ：http://localhost/
- phpMyAdmin：http://localhost:8080/
- 公開API：http://localhost/api/v1/books

上記は標準ポートの場合です。検索・レポート等の[書籍管理](docs/book-management.md)、[読書計画・通知](docs/reading-plan.md)、[読書レポート](docs/reading-report.md)の詳細は各資料を参照してください。
