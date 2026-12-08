# DB設計・ER図（業務9テーブル）

> 2〜5節は業務9テーブルの現行設計を示す。出版日はDB上NULL許可、Web/APIの登録・更新入力は必須とする。
> 最新の実Schema照合結果と提出用テーブル仕様書・ER図の完成承認は、末尾のMS17・Issue #108節を参照。
> 基本版、Issue #79・#91・#94、MS15・MS16の記録は当時の設計・検証履歴として保持する。過去の任意入力契約や開発DBへの適用保留を現行状態と混同しない。
> 出版日変更・復旧の履歴は[MS13統合記録](ms13-integration-verification.md)、読書計画・通知の業務実装と検証履歴は[読書計画記録](reading-plan.md)を参照。

## 1. 対象と根拠

本資料は、業務9テーブル・65カラムと関連する管理用テーブルの現行設計を参照するリポジトリ内資料である。
2026-12-07のMS17照合結果は末尾節に集約し、技術的整合、OXYの完成承認、PMの承認範囲を区別する。
提出用テーブル仕様書を置き換えるものではない。

### 基本版の照合記録（2026-11-20時点）

- 記録日：2026-11-20
- 関連Issue：#56
- 要件資料：Bookshelf要件シート20261114版
- 参照：シート11・12、関連PM回答
- 対象：基本機能の実装済み業務テーブル

基本7テーブルは、上記記録時点のMigration・Model・MySQLの
テーブル定義を最終照合した結果を記録する。
Issue #91の追加2テーブルは、2026-12-03の実Migrationと
ユーザー共有のtesting DB検証結果に基づいて追記する。
この追加時点のtesting検証は、当時の開発用DBへの適用済みを意味しない。現在の実Schema確認結果は末尾のMS17節を参照する。

公式のテーブル仕様書を置き換えるものではない。

## 2. ER図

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
    users ||--o{ reading_plans : plans
    books ||--o{ reading_plans : has_plans
    users |o..o{ notifications : "logical_notifiable_no_FK"

    users {
        bigint id PK
        string email UK
    }

    books {
        bigint id PK
        bigint user_id FK
        string isbn UK
        date published_date "NULL許可"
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

    reading_plans {
        bigint id PK
        bigint user_id FK
        bigint book_id FK
        date target_date
        string status
        datetime completed_at
        datetime expired_at
        timestamp created_at
        timestamp updated_at
        tinyint active_slot "UNSIGNED VIRTUAL"
    }

    notifications {
        char id PK "UUID CHAR(36)"
        string type
        string notifiable_type
        bigint notifiable_id "logical reference only"
        text data "JSON snapshot"
        timestamp read_at
        timestamp created_at
        timestamp updated_at
    }
```

ER図には関連を理解するための主要カラムを記載する。
全カラムの型・桁数・NULL制約等は、
公式テーブル仕様書とMigrationを参照する。

本図の実線はDB外部キーの関連、通知への破線は論理関連を表す。
通知はnotifiable_typeとnotifiable_idで関連先を識別する標準ポリモーフィック構造であり、
本アプリではUserのNotifiableから利用する。物理FKによる存在保証はなく、
他のnotifiable型や関連先削除後の通知もDB上は許容する。
data内のreading_plan_id・book_idはスナップショット情報であり、
計画・書籍への物理FKやER図の関連線を追加しない。

2026-12-03、ユーザーがGitHub上で本Mermaid ER図の正常表示を目視確認したと共有した。
STEP 5-D-1の正式作業指示に基づく確認記録であり、今回Codexが再描画・再検証した結果ではない。

## 3. テーブル構成

| テーブル | カラム数 | 役割 |
|---|---:|---|
| users | 11 | 会員 |
| books | 10 | 書籍 |
| genres | 4 | ジャンル |
| reviews | 7 | レビュー |
| book_genres | 5 | 書籍とジャンルの関連 |
| favorites | 5 | 会員のお気に入り書籍 |
| review_likes | 5 | 会員のレビューいいね |
| reading_plans | 10 | 読書計画のDB・モデル基盤（ユーザー承認済み採用仕様） |
| notifications | 8 | Laravel標準DB通知基盤（ユーザー承認済み採用仕様） |
| 合計 | 65 | 基本7テーブル47カラム＋追加2テーブル18カラム |

主ER図には業務9テーブルを掲載し、以下の管理用4テーブルを省略する既存採用方針を維持する。管理表の掲載不要についてPMが明示承認したという意味ではない。

| 管理用テーブル | カラム数 | 役割 |
|---|---:|---|
| password_reset_tokens | 3 | パスワード再設定用トークン |
| failed_jobs | 7 | 失敗ジョブの記録 |
| personal_access_tokens | 10 | Sanctumの認証トークン |
| migrations | 3 | Migration適用履歴 |
| 合計 | 23 | 業務9表・65カラムと合わせて13表・88カラム |

上記の表数・カラム数はSTEP 4-Bの開発DB実測結果とも一致したという引継ぎ情報に基づく。今回の資料整備でDBを再照会した結果ではない。
追加2テーブルのMigration実装・testing検証と開発用DBへの適用保留はIssue #91時点の履歴。
2026-12-04の新規隔離DBでの確認結果は末尾のIssue #94節に記録する。

## 4. 外部キーと削除時動作

| 参照元 | 参照先 | ON DELETE |
|---|---|---|
| books.user_id | users.id | RESTRICT |
| reviews.user_id | users.id | RESTRICT |
| reviews.book_id | books.id | CASCADE |
| book_genres.book_id | books.id | CASCADE |
| book_genres.genre_id | genres.id | RESTRICT |
| favorites.user_id | users.id | RESTRICT |
| favorites.book_id | books.id | CASCADE |
| review_likes.user_id | users.id | RESTRICT |
| review_likes.review_id | reviews.id | CASCADE |
| reading_plans.user_id | users.id | RESTRICT |
| reading_plans.book_id | books.id | CASCADE |

全11関係のON UPDATEはMigrationでは明示せず、STEP 4-Bの実Schema照合で得たUPDATE_RULEはすべてNO ACTIONである（実測結果の受領記録。詳細は末尾のMS17節）。

書籍削除時は関連レビュー・ジャンル紐付け・
お気に入りが削除される。
レビュー削除に伴い、そのレビューへのいいねも削除される。
書籍に関連する全会員の読書計画も削除される。
notificationsには書籍・計画への物理FKを持たせず、通知履歴を保持する。

アプリケーションは関連書籍の有無を確認し、紐付く書籍があるジャンルの削除を許可しない。これとは別に、DBのbook_genres.genre_idのRESTRICT制約が参照中のジャンル削除を防ぐ。

## 5. 主要なDB制約

### 一意制約

- users.email
- books.isbn
- genres.name
- book_genres：book_idとgenre_idの組み合わせ
- favorites：user_idとbook_idの組み合わせ
- review_likes：user_idとreview_idの組み合わせ
- reading_plans：user_id・book_id・active_slotの組み合わせ。進行中だけactive_slotが1となり、完了・期限切れの複数履歴を許容する

### 入力値・NULL制約

- reviews.rating：1〜5のCHECK制約
- reviews.comment：NULL許容
- books.published_date：DATE・DB上NULL許可。Web/APIの登録・更新入力は必須で、省略・NULL・空文字を拒否する。既存NULLデータの読取・表示は維持する
- books.description・image_url：NULL許容
- reading_plans.status：in_progress・completed・expiredの3値に限定するCHECK制約。大小文字・末尾空白も区別する

出版日の現行入力契約は、12月5日最終PM共有回答とSTEP 2の実装・検証結果を承認済み作業指示から引き継いだもの。会議の逐語原文を今回直接取得したものではない。
Issue #79当時の任意入力・更新省略時の保持・明示NULL許可は末尾の履歴として保持し、現行の入力契約には適用しない。

usersはtwo_factor_secret・two_factor_recovery_codes・two_factor_confirmed_atのNULL許可3カラムを含む11カラム構成を維持する。
2FA関連カラムを物理的に保持することと、現在2FA機能を有効化していないことを区別する。

### 業務上の制約との区別

- 同一ユーザーによる同一書籍への複数レビューを許可する。
- 自己登録書籍のお気に入り登録を許可する。
- 自己レビューへのいいねを許可する。
- レビュー編集時のコメント必須化はFormRequestで扱う。

## 6. 検証記録

以下は基本版の検証履歴。Issue #91の検証対象・実測値・制約は[読書計画記録](reading-plan.md)を参照する。

- Model4クラス、リレーション12定義を確認。
- 基本業務7テーブルの定義・主要制約を照合。
- Migration11本の適用状況を確認。
- DB制約・リレーション・Seederの回帰検証を実施。
- ジャンル登録・更新・削除の障害時ロールバックを検証。

テーブル構造を変更する場合は、
公式要件・Migration・Model・本資料・関連テストを
併せて確認する。

## 7. 関連資料

- [README](../README.md)
- [MS10モデル・DB関連検証記録](ms10-model-verification.md)
- [MS10最終統合検証記録](ms10-final-verification.md)
- [読書計画・通知の採用仕様・検証記録](reading-plan.md)


## Issue #79：books.published_dateのNULL許容

以下はIssue #79当時の設計・検証履歴である。DBのNULL許可は維持するが、入力の任意化に関する記録は現行仕様ではない。

- 公式20261121版シート11 G14とユーザー承認に基づき、新規2026_11_26_000000_make_books_published_date_nullable.phpを追加する。既存create_books_tableの定義は履歴として保持する。
- DATE型、既存日付、他カラム、一意制約、外部キー、関連データは変更しない。MySQL標準DDLを使用し、追加依存は不要とする構成。
- downはNULL行があれば理由の分かる例外で停止する。NULLなしの場合だけNOT NULLへ戻し、削除や架空日付の補完はしない。実復旧は並行書き込みを停止し、データと対象Migrationを確認する別工程。
- 保存検証の任意化はDBのNULL許可と区別する。Web/API登録省略はNULL、更新省略は保持、明示空値はNULLという保存仕様は今回のユーザー承認済み設計。H077のPM回答済みとは扱わない。
- Bookのdateキャスト、既存のNULL対応表示を維持する。API Resourceの日付変換だけをNULL対応にする。提供Bladeの必須マークは表示制約として残す。
- Migrationテストはtesting内の接頭辞付き専用テーブルに隔離する。通常業務テーブルとMigration履歴には触れず、DDL後の片付けと接続復元をfinallyで行う。ユーザー実行の隔離テスト結果はMS13統合記録を参照。
- ユーザー共有では開発DBへの適用後に出版日のNULL許可とMigrationのRanを確認した。開発DBの全データ比較・実rollback・バックアップ復元は未実施。

## Issue #91：読書計画・通知のDB基盤（2026-12-03）

以下はIssue #91当時の設計・承認・検証記録を保持したもの。開発DBの現状と最新の承認範囲は末尾のMS17節を参照する。カラム・制約等の採用設計は維持している。

2026-12-03のユーザー最終承認により、現行DB・モデル設計を採用仕様として確定した。
H123およびH127〜H130に関する既存実装方針案はすべてユーザー承認済みで、PM回答・正式承認は未取得として区別する。
PM回答待ちを理由とするPR #96のマージ・Issue #91のClose保留を解除する。今回の承認による設計・実装内容の変更はない。
公式Excel原本は今回直接参照できていない。PM回答の要約は正式作業指示から受領し、
型・制約は次の実Migrationから転記した。生成ER図画像は実装根拠に使用しない。

- [reading_plans Migration](../database/migrations/2026_12_03_000000_create_reading_plans_table.php)
- [notifications Migration](../database/migrations/2026_12_03_000001_create_notifications_table.php)

### reading_plansのカラム

| カラム | MySQL型 | NULL許可 | DEFAULT | キー・属性 | 用途 |
|---|---|---|---|---|---|
| id | BIGINT UNSIGNED | NO | 明示なし | PK・AUTO_INCREMENT | 計画ID |
| user_id | BIGINT UNSIGNED | NO | 明示なし | FK → users.id | 計画所有者 |
| book_id | BIGINT UNSIGNED | NO | 明示なし | FK → books.id | 対象書籍 |
| target_date | DATE | NO | 明示なし | 下記索引 | 時刻を持たない期日 |
| status | VARCHAR(32) | NO | 'in_progress' | CHECK・下記索引 | 状態の内部値 |
| completed_at | DATETIME(0) | YES | NULL | なし | UTCの読了日時 |
| expired_at | DATETIME(0) | YES | NULL | なし | UTCの実際の失効処理日時 |
| created_at | TIMESTAMP(0) | YES | NULL | なし | Laravel標準の作成日時 |
| updated_at | TIMESTAMP(0) | YES | NULL | なし | Laravel標準の更新日時 |
| active_slot | TINYINT UNSIGNED | YES | 指定なし（生成列） | VIRTUAL・複合UNIQUE | 進行中の重複制御 |

期日はDATE、業務日時はUTCのDATETIMEとして扱う。DATETIME採用は業務日時の格納範囲を確保するためで、
標準timestampsのTIMESTAMPをDATETIMEへ変更したものではない。
業務上の状態変更・日時設定は後続Issueの責務とし、状態と日時の複合CHECKは追加していない。

### reading_plansの生成列・制約・索引

生成式は`CASE WHEN status = 'in_progress' THEN 1 ELSE NULL END`。
通常列のINSERT・UPDATEに応じてDBが再計算し、Modelから生成列を書き込まない。
UNIQUEに含まれるNULLを許容することで、同じ会員・書籍の完了・期限切れ履歴を複数保持できる。
単純なUNIQUE(user_id, book_id, status)は使用しない。

| 種別 | 名前（接頭辞なしの場合） | 対象・条件 | 用途・動作 |
|---|---|---|---|
| PK | PRIMARY | id | 主キー |
| INDEX | reading_plans_user_target_index | user_id, target_date | 本人の全状態一覧 |
| INDEX | reading_plans_user_status_target_index | user_id, status, target_date | 本人の状態別一覧 |
| INDEX | reading_plans_status_target_index | status, target_date | 失効・通知候補抽出 |
| INDEX | reading_plans_book_id_index | book_id | 書籍FK・関連計画取得 |
| UNIQUE | reading_plans_active_unique | user_id, book_id, active_slot | 同一会員・書籍の進行中のみ1件 |
| FK | reading_plans_user_id_foreign | user_id → users.id | ON DELETE RESTRICT |
| FK | reading_plans_book_id_foreign | book_id → books.id | ON DELETE CASCADE |
| CHECK | reading_plans_status_check | CAST(status AS BINARY) IN ('in_progress', 'completed', 'expired') | 3値以外・大小文字違い・末尾空白を拒否 |

ON UPDATEは明示していない。FKは仮想生成列を参照せず、通常のuser_id・book_idを使用する。
通常索引・UNIQUEを先に作り、その後FKを追加する。
各通常索引は対象列・列順が異なり、全状態一覧・状態別一覧・日次候補・書籍FKを分担する。
実行計画による最適化は未実施であり、最適な索引構成であることまでは保証しない。

接頭辞がある場合、FK・CHECK名には実装が接頭辞を明示付与する。
reading_plansの明示INDEX・UNIQUE名には接頭辞を付けず、テーブル内で使用する。
Schema作成・CHECK追加SQL・downは同じMigration接続を使用し、テーブル名はGrammarで引用する。
二組の接頭辞付き隔離テーブルで制約名の非衝突を検証済み。
検証した13文字接頭辞では、標準通知索引を含む最長索引名は62文字で64文字以内。
任意の長さの接頭辞への対応を検証済みとは扱わない。

### notificationsのカラム・関連

Laravel 10標準notifications.stubと同じ定義を使用する。標準8カラムで、dataはJSON型ではなくTEXT型。

| カラム | MySQL型 | NULL許可 | DEFAULT | キー・属性 | 用途 |
|---|---|---|---|---|---|
| id | CHAR(36) | NO | 明示なし | PK（PRIMARY）・UUID、AUTO_INCREMENTなし | 通知ID |
| type | VARCHAR(255) | NO | 明示なし | なし | Notificationクラス識別子 |
| notifiable_type | VARCHAR(255) | NO | 明示なし | 標準複合INDEX | 通知先Modelの型 |
| notifiable_id | BIGINT UNSIGNED | NO | 明示なし | 標準複合INDEX、物理FKなし | 通知先ModelのID |
| data | TEXT | NO | 明示なし | なし | 配列をJSONで保存する通知内容 |
| read_at | TIMESTAMP(0) | YES | NULL | なし | 既読日時、NULLは未読 |
| created_at | TIMESTAMP(0) | YES | NULL | なし | 作成日時 |
| updated_at | TIMESTAMP(0) | YES | NULL | なし | 更新日時 |

標準索引はPRIMARY(id)と`notifications_notifiable_type_notifiable_id_index`の
非一意索引(notifiable_type, notifiable_id)。後者の自動生成名には接続のprefix_indexes設定に従って接頭辞が付く。
未読件数専用の追加索引、送信台帳、独自通知補助テーブルは追加していない。

Userの既存Notifiableが標準ポリモーフィック関連を提供する。DB外部キーはUserにも書籍・計画にも設けない。
通知dataのIDは追跡用の値であり、削除後の画面表示を関連レコードの再取得に依存させない。
書名・期日・本文等のスナップショットはIssue #93で通知発行時に組み立てる。

### 適用・復旧と検証範囲

upは新規2テーブルだけを追加し、既存7テーブルの構造・データを更新しない。
downは新規2テーブルと全計画・通知データを削除するため、親テーブル保持と新機能データ保持は区別する。
MySQL DDLには暗黙コミットがあり、テーブル作成とCHECK追加は別DDLである。
途中失敗時は部分適用状態・Migration履歴・データ・バックアップを確認し、無条件に再実行・初期化しない。
再適用だけで削除済みデータは復元されない。

適用・down・再適用の実測確認はtesting内の隔離検証。開発用DBへのMigration適用は保留中で、
今回もDB照会・適用・rollbackは行っていない。
詳細な復旧条件、実測検証記録、未検証条件は[読書計画記録](reading-plan.md)を参照する。

## Issue #94：新規隔離DBでの適用・初期データ検証（2026-12-04）

基準HEAD 27a8c3edfeba4595a269206f0c7fdd901b478e3aとIssue #94の変更5ファイルを反映した新規隔離環境でのユーザー実測結果。
今回のIssueではMigration・Model・テーブル構造・既存ER図を変更していない。

| 確認内容 | 実測結果 |
|---|---|
| Migration適用 | 14/14成功 |
| テーブル数 | Laravel管理テーブルを含め13件。上記ER図の業務9テーブルとは集計範囲が異なる |
| reading_plans／notifications | カラム名・件数を確認。10カラム／8カラムで既存設計と一致 |
| DatabaseSeeder | 7/7成功、公式計画6件・ID 1〜6を再現 |
| 初期保存値 | 所有者・ISBN・期日・状態・読了／失効日時が全件一致 |
| active_slot | 進行中5件は1、完了1件はNULL。生成結果が一致 |
| 既存開発DB | 初期投入時の比較基準と一致。最終確認の範囲は下記を参照 |

今回のカラム名・件数・初期保存値の確認と、先行Issue・自動テストで確認した型・FK・CHECK・UNIQUE等の検証は区別する。
すべての制約・既存Seeder要件をこの隔離環境で独立に再検証したとは扱わない。
本資料更新でCodexはDB接続・Migration・Seeder・テスト・隔離環境操作を行っていない。
ユーザー承認により隔離環境だけを一時15:00 JSTへ変更したSchedule実行で、ID 3の失効・3種類の通知3件を確認した。
通知既読化・他会員認可・同日逐次再実行・期限切れ計画再開も確認済み。再開後は計画6件（進行中5・完了1・期限切れ0）・通知3件を維持し、既存通知の旧期日も保持した。
正式Kernelは20:00 JSTのまま変更せず、隔離Kernelも基準HEADへ復元して両Kernelのバイト一致を確認した。この15時検証終了時点では正式20:00実起動は未確認だった。後続の正式20時補足は次節を参照する。
2026-12-04 16:33:17 JSTの最終保全では、既存開発DBのusers・books件数、reading_plans・notificationsの件数と全保存値ハッシュが比較基準と一致した。
全テーブルの全保存値の確認ではない。これらはユーザー実測であり、本資料更新によるDB照会・再検証ではない。
当時、実際の同時実行試験・最終提出CommitのREADME再現・最新Coverageを継続管理とした。後続の測定結果と未解消範囲は次節、履歴は[読書計画記録](reading-plan.md)の15節を参照する。

## MS15正式20時補足・MS16検証への参照（2026-12-05追記）

前節の14 Migration、13テーブル、初期計画6件、15時実行、16:33:17 JST保全は当時の履歴として保持する。
2026-12-04の正式20:00 JSTでは、既存MS15隔離環境でSchedule実起動・同日先行処理後の再実行を確認した。
reading-plans:send-remindersは20:00:00 JST（11:00:00 UTC）、256ms DONE、新規通知0・新規失効0、終了コード0、総合PASS。
一時15時の失効1件・3種類の通知生成とは別のユーザー実測であり、今回MS16で再実行した結果ではない。

| 対象・経路 | 保全確認の範囲 |
|---|---|
| MS15正式20時・隔離DB | 計画6件（進行中5/完了1）・通知3件（既読1/未読2）、両表全保存値SHA-256一致。既読07:04:27 UTC維持 |
| 同・既存開発DB | users/books件数、reading_plans/notifications件数・全保存値ハッシュが比較基準と一致 |
| MS16 Web認可拒否 | books/book_genres/reviews/favorites/review_likes/reading_plans/notificationsの7表、Fixtureの全行・全保存値を厳密比較 |
| MS16計画・通知CSRF／失効保存障害 | books/reading_plans/notificationsの3表、Fixtureの全行・全保存値を比較 |

API7表・Seeder4表等の既存比較も経路別に扱い、全経路の全9表・全テーブル全保存値保全へ拡張しない。
testing内のrollback検証を、開発DBの実rollback・バックアップからの復元や独立した永続Commitの証拠にしない。
正式・隔離Kernelは一致し、補足ではDB初期化・Seeder再実行・正式設定変更なし。最終Worker停止もユーザー報告である。
テーブル仕様・カラム・制約・Migration設計・ER図は今回変更していない。H123のPM正式承認待ちも維持する。

MS16の2026-12-05対象Commit `12e3b68aae47f692f0239c3712cd79f8bc08bf06`では、
1,313ケース・18,206 assertions、Failure／Error／Skipped各0・既知Deprecation1、app全体Line96.05%（1,558／1,622行）、Pint272ファイルPASSを確認した。
検証条件と未実行64行・残件は[MS16統合検証記録](ms16-integration-verification.md)、正式20時の詳細は[読書計画記録16節](reading-plan.md)を参照する。
内部Excelの38セルは6-D-1で補正済み。前回の保存版未検出は、2026-12-06のユーザー実機再確認・印刷範囲補正・保存と6-D-3-R1の読み取り照合で解消し、内部管理用Excelを確定、AC-04を記録範囲で適合と判定した。保存版のサイズ・SHA-256と比較結果はMS16統合検証記録13節を参照。新規clone再現、全テーブル保全、実DB復旧等の未検証範囲は維持する。

## MS17・Issue #108：現行DB設計と最新照合結果（2026-12-07）

### 対象版と根拠

- ブランチ：feature/issue-108-final-requirements-alignment。
- 基準HEAD：`4fd21bff8f6c6dbe726533e4c74905b02a380565`。
- 照合対象：上記HEADにSTEP 2・STEP 3の追跡済み12ファイルの変更と、新規`app/Policies/NotificationPolicy.php`を加えた状態。本Markdown整備前の対象であり、HEAD単独の検証結果ではない。
- 根拠：STEP 4-C-3のOXY承認済み作業指示で受領したSTEP 4-A・STEP 4-Bの照合結果、およびSTEP 4-C-2・STEP 4-C-2-Rの完成承認。

本節の実測値・原本調査・完成承認は受領した引継ぎ情報として記録する。今回CodexがDBへ再接続し、正式要件原本・実測ログ・完成版Excelを独立して再照合した結果ではない。今回の変更は本Markdownのみで、DB設計・実装を新たに変更していない。

### STEP 4-Bの開発DB実Schema照合結果

| 確認項目 | 受領した確認結果 |
|---|---|
| 開発DB／MySQL | laravel／8.4.11 |
| Migration | 14本、適用済み14本 |
| 業務テーブル | 9表・65列 |
| 管理用テーブル | 4表・23列 |
| 全テーブル・カラム | 13表・88列 |
| PRIMARY KEY | 13件 |
| 物理FK | 11関係。DELETE動作は4節と一致、全UPDATE_RULEはNO ACTION |
| 非PK UNIQUE | 9件 |
| 非一意INDEX | 12件 |
| 全物理索引 | 34件（PK13＋非PK UNIQUE9＋非一意INDEX12） |
| CHECK | 2件、いずれもENFORCED=YES |
| VIRTUAL生成列 | active_slotの1列 |
| ストレージエンジン／テーブル照合順序 | 全13表InnoDB／utf8mb4_unicode_ci |
| 取得処理 | 読み取り専用トランザクション正常終了、取得コマンド終了コード0 |

静的照合と実測ログの統合判定は、Migration・Model・実DBについて確認範囲内の修正必須事項0件。過去の隔離DB検証とは対象・時点を区別し、この値を新たなテスト実行結果や実DB復旧の保証へ拡張しない。

reading_plansの状態CHECK、VIRTUAL生成列active_slot、進行中の複合UNIQUE、通常索引4件、JST基準の期日判定とUTC業務日時保存は既存採用設計を維持する。notificationsもUUID主キー、TEXT型dataへのJSON内容保存・arrayキャスト、morph関連と非一意複合索引、書籍・計画削除後の履歴保持を維持する。詳細定義は上記Issue #91節を参照する。

### 提出用テーブル仕様書・ER図の完成承認

STEP 4-C-2・STEP 4-C-2-Rは、OXYの完成承認により完了したという引継ぎを受領した。
提出時の実装状態を示す業務9表・65カラム、現行ER図、FK削除時の操作、必要な実装上の考慮ポイントを掲載する。PM回答・ヒアリング番号・内部検証履歴は提出用テーブル仕様書には掲載しない。本Markdownは履歴を保持するリポジトリ内資料として扱う。

Googleドライブ上の提出用要件シートへの挿入後、エラーが表示されなくなったことをOXYが確認して完成承認した。Excel修復警告の技術的な発生原因を独立して特定したという意味ではない。今回、Excelの再編集・追加検品は行っていない。

### GAP-10・SD-18と承認範囲の整理

| 確認段階 | 現在の扱い |
|---|---|
| 正式要件原本の調査 | STEP 4-Aの調査結果を引継ぎ。今回の原本直接確認ではない |
| 採用設計の整理 | ユーザー承認済み採用設計を維持 |
| Migration・Modelの静的照合 | STEP 4-Bの確認範囲内で修正必須事項0件 |
| 開発DB実Schemaの詳細照合 | 上記実測結果を受領。今回のDB再照会ではない |
| 提出用テーブル仕様書・ER図 | OXYによる確認・完成承認を受領 |

技術的な整合確認とOXYの完成承認を、PMによる応用DB詳細定義・ER図の包括的承認へ読み替えない。PMの包括的な承認範囲と12月5日最終PM会議の逐語原文は引き続き未確認であり、GAP-10・SD-18を包括的に解消済みとは扱わない。

### 後続工程への引継ぎ

- STEP 4-D：本資料の現行仕様・履歴区分、ER図、提出用テーブル仕様書との対応を最終確認する。
- STEP 5：後続の承認範囲に従い、README・API仕様等の資料との現行仕様の対応を確認する。本工程では変更しない。
- STEP 6：必要な統合検証記録・GAP-10・SD-18の管理状態更新へ、技術的照合結果、完成承認、PM承認範囲の残存事項を引き継ぐ。
