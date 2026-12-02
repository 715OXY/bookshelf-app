# マイ読書レポート：取得基盤の設計・検証記録

> 1〜12節はIssue #84の資料作成時点の履歴として保持する。そこに記載された未実装・未コミット・保留状態、行番号、ハッシュは当時のもの。
> 13〜19節はIssue #85、20〜27節はIssue #86 STEP 08時点の履歴として保持する。過去の暫定仕様・PM回答未確認・実測値は当時の記録であり、現在の状態へ一律に上書きしない。
> 現在適用する正式仕様、H094変更履歴、STEP 10-Eの最終品質検証と残存事項は28節を参照する。
> Issue #87の応用Seeder・統合検証・最新品質実績と残存事項は29節を参照する。

## 1. 資料概要

- 対象マイルストーン：14. ★ マイ読書レポート
- 対象Issue：[Issue #84「［マイ読書レポート］集計仕様整理・認証基盤の実装」](https://github.com/715OXY/bookshelf-app/issues/84)
- 作成日：2026-11-26
- リポジトリ：715OXY/bookshelf-app
- 作業ブランチ：feature/issue-84-reading-report-foundation
- 検証基準コミット：ecfdace05495b6dfd7afdbf58f9fd4aacdca0cac
- 開発標準：Laravel AI駆動開発標準 v1.0 — Lite、AGENTS.md v1.2
- 検証対象：基準コミットに取得基盤・テストの未追跡3ファイルを加えた未コミット状態。本資料はその検証後に追加した記録。
- 適用範囲：本人限定取得基盤の設計・検証と、未確定集計・画面接続の引継ぎ。提出コミット、Issue #84のPR・マージ結果は未確定。

実行検証の数値は、ユーザーがWSLで実行しChatGPTが共有ログをレビューしたものとして、STEP 08依頼で提示された記録に基づく。今回Codexがテスト等を新たに実行・計測した結果ではない。

## 2. 正式要件と参照資料

### 正式要件

原本：最新版_奥島 聖吾さん_新模擬案件_Bookshelf_要件シート_20261121.xlsx。プロジェクト資料保存先の原本を読み取り参照し、開発リポジトリへ複製・変更していない。

| シート名・セル範囲 | 確認した要件 |
|---|---|
| シート3 開発プロセス E17:E20 | Laravel標準命名・PSR-12、Pint、Eloquentと先読み、ControllerとService等の責務 |
| 同 E28:E30 | 型宣言、主要メソッドのPHPDoc、Collection活用。特にレポートで徹底 |
| シート5 画面設計 D21:I21 | PG14、GET /reports、認証必須、ログインユーザーの読書統計 |
| シート7 機能要件 C48:I48 | 認証時に4統計、未認証時は/login。読了冊数はユニーク書籍数。高評価書籍・ジャンル別傾向は各最大5件、詳細リンク付き |
| シート9 シーディング要件 D11:F12 | 書籍登録者のランダム化、評価1〜5・指定の評価別日本語コメント、各書籍2〜4レビュー、ランダム投稿者 |
| シート11 データ要件 D35 | 同一会員・同一書籍への複数レビューを許可 |
| シート12 テーブル仕様書 E43:J46 | レビュー投稿者・対象書籍の外部キー、unsigned tinyintの評価と1〜5のCHECK制約、コメントNULL許可 |

### PM回答・既存実装・承認方針の区分

| 区分 | 根拠と扱い |
|---|---|
| PM明示回答 | ヒアリングシートH008（行10 J:L）は複数レビュー可。K列の1書籍1件案を回答として採用しない |
| PM明示回答 | H016（行18 J:L）は安全な同一アプリの元GETへのログイン後復帰を承認 |
| PM明示回答 | H057・H058（行59・60 J:P）は基本テーブル設計・関連削除方針を確認。レポート集計の個別承認ではない |
| 他機能固有の回答 | H069・H070（行70・71 J:L）はランキングの複数レビュー計上・第2ソート。レポートへ自動適用しない |
| 既存実装 | Model・Migration・提供Blade・認証機構と今回の取得Service／テストを直接確認。詳細は4・6・7節 |
| ユーザー承認 | 2026-11-26の方針A：取得基盤先行・画面公開延期。テスト責務分割も同日に承認 |
| 未確定の開発案 | 5節の集計・副ソート・丸め案。ユーザーによるヒアリング文案承認とPM仕様承認を区別する |
| 前PJ参考情報 | クラス200行・関数80行規約。Bookshelfへの正式適用範囲は未確認。8節参照 |

既存資料は[レビュー機能記録](review-validation.md)、[Advanced Blade引継ぎ](ms11-advanced-blade-handover.md)、[MS12統合検証](ms12-integration-verification.md)、[MS10最終検証](ms10-final-verification.md)を参照した。過去の未実装・検証数値は当時の履歴として扱う。

今回確認した原本ではH091〜H095のB92:B96に番号のみ存在し、質問・回答本文は空欄だった。原本より後の回答資料は未取得。番号の存在だけで質問登録・回答済みとは判定しない。

## 3. 実装範囲と段階実装方針

Issue #84は仕様整理・本人限定レビュー取得・先読み・Collection提供・対応テストを対象とする。最新版Issue本文も画面公開を後続へ移管した方針Aと一致している。

未完成の統計を0値・空リストで代用すると、提供Blade上で実際の対象なしと区別できない。そのためController・公開ルートへ暫定データを接続せず、4種類の統計が揃うIssue #86で接続する。提供Blade・ナビゲーションは変更しない。

| Issue（2026-11-26に本文を確認、いずれもopen） | 責務 |
|---|---|
| [#84：集計仕様整理・認証基盤の実装](https://github.com/715OXY/bookshelf-app/issues/84) | 仕様整理・本人限定取得基盤 |
| [#85：基本サマリー・評価分布の実装](https://github.com/715OXY/bookshelf-app/issues/85) | 画面公開前の基本統計・評価分布 |
| [#86：高評価書籍・ジャンル別評価傾向TOP5の実装](https://github.com/715OXY/bookshelf-app/issues/86) | TOP5と、4統計完成後のController・認証ルート・Blade接続 |
| [#87：応用Seeder対応・統合検証・資料更新](https://github.com/715OXY/bookshelf-app/issues/87) | 応用Seeder、マイルストーン全体の統合検証・資料更新 |

#85の目的等には画面表示の記述もあるが、作業内容で画面公開前の実装・検証と明示され、#86に公開時期が記載されている。LMS側の責務変更の反映状況は未確認。Issue #84の基盤完成をマイルストーン全体の完成とは扱わない。

## 4. 本人限定レビュー取得基盤の設計

[ReadingReportService](../app/Services/ReadingReportService.php)（11〜22行）の実装契約：

- クラス：App\Services\ReadingReportService
- メソッド：getReviewsFor(User $user): Collection
- 戻り値：Illuminate\Database\Eloquent\Collection、PHPDocはCollection<int, Review>
- 呼出側が認証済みと確認した保存済みUserを渡す。Service単体ではHTTP認証を保証しない。
- $user->reviews()->with('book.genres')->get()で、投稿者をDBクエリ段階で限定する。
- 書籍登録者・出版日・評価で絞り込まず、重複排除・集約・件数制限を行わない。
- 本人が他会員登録本へ投稿したレビューを含み、本人登録本への他会員投稿は含まない。
- 同じ本への複数レビュー、ジャンル未所属書籍を保持する。0件時は空のEloquent Collection。
- 取得順序を保証しない。Request・Auth・HTTP応答・ダミー集計は持ち込まない。

関連は[User::reviews](../app/Models/User.php)（58〜60行）、[Review::book](../app/Models/Review.php)（34〜36行）、[Book::genres](../app/Models/Book.php)（44〜51行）、[Genre::books](../app/Models/Genre.php)（19〜26行）を使用する。

[reviews Migration](../database/migrations/2026_11_06_044525_create_reviews_table.php)（15〜30行）は会員・書籍への外部キー、評価1〜5のCHECKを持ち、会員・書籍の複合UNIQUEは持たない。[book_genres Migration](../database/migrations/2026_11_06_044526_create_book_genres_table.php)（14〜24行）は多対多と組合せUNIQUEを定義する。

集計前のReview Modelと先読み済み関連をCollectionとして提供する。後続では承認仕様に応じてmap・groupBy・flatMap等を使う。今回、4統計の集計や$statsの生成は実装していない。

後続Controllerは[既存auth:webグループ](../routes/web.php)（22〜82行）と[Request::user()の既存例](../app/Http/Controllers/FavoriteController.php)（61行）に整合させ、外部入力のuser_idで対象会員を選ばない。通常HTMLの未認証時は[Authenticate](../app/Http/Middleware/Authenticate.php)（13〜15行）による/login誘導を利用する。これらは未実装のレポートControllerへの引継ぎ条件であり、今回のHTTP認証検証済み証拠ではない。

## 5. 集計仕様とPM確認事項

正式要件は基本サマリー・評価分布・高評価書籍TOP5・ジャンル別評価傾向TOP5を要求する。以下の案は未実装であり、PM明示回答を確認するまで正式仕様として確定しない。

| 確認項目 | 正式要件／確認済みの表示制約 | PM確認用の提案・未確定範囲 |
|---|---|---|
| 基本統計・評価分布 | 読了冊数はユニーク書籍数。総レビュー数・平均・星1〜5の分布を表示 | 投稿レビューを全件個別計上し、平均も本人の全レビューから算出。読了書籍だけ重複排除 |
| 高評価書籍TOP5 | 4星以上、評価降順、最大5件、書籍詳細リンク | 本人の評価対象本を重複表示せず、同一書籍の最高評価を代表値とし、その値で4以上を判定 |
| ジャンル別傾向TOP5 | ジャンル別平均と件数、最大5件、詳細リンク | 本人レビューを各所属ジャンルへ1件ずつ計上。平均はそのレビュー単位で算出。未所属はこの統計だけ対象外 |
| 同順位・副ソート | 各TOP5は最大5件。Bladeの順位は添字+1 | 書籍：代表評価降順→書籍作成日時降順→書籍ID降順。ジャンル：丸め前平均降順→件数降順→ジャンルID昇順。表示は連番 |
| 丸め・0件 | Bladeの表示条件は6節の事実として確認 | 中間計算は丸めず表示を小数第1位へ。0件は件数・冊数0、分布5区分すべて0、TOP5は空。平均の内部値0.0／null等は保留 |

各ジャンルへ計上する案では、ジャンル件数の合計が総レビュー数を上回り得る。これは承認前の案の性質であり、確定した集計挙動ではない。対象が5件未満なら実件数を表示する案も後続で確認する。

ヒアリング登録状況は次のように区別する。

| 確認事項 | 状況・根拠 |
|---|---|
| 基本統計・評価分布 | H091の登録はユーザー共有の先行記録に基づく。今回原本の質問・回答本文は空欄 |
| 高評価書籍の代表評価・抽出 | H092の登録は同上。回答未確認 |
| ジャンル別計上単位 | H093の登録は同上。回答未確認 |
| 同順位・副ソート | 対応する登録番号・登録状況は未確認 |
| 丸め・0件 | 対応する登録番号・登録状況は未確認 |

原本にH094・H095という番号はあるが、上記2件への割当・登録完了を推測しない。新しいPM明示回答は今回確認できていない。回答入手時は内容・根拠・従来案との差分を記録し、承認手順を経て後続コードへ反映する。

## 6. 提供Bladeのデータ契約

[reports/index.blade.php](../resources/views/reports/index.blade.php)を参照した後続実装向けの契約整理。現在のServiceはこの構造を生成・返却しない。

| キー | 型・内容 | 参照行・表示上の条件 |
|---|---|---|
| $stats | 必須キーを持つ配列互換構造。実装案は連想配列 | キー欠落の代替処理なし |
| summary | total_reviews・books_read・average_ratingを持つ配列互換構造 | 16〜29行 |
| summary.total_reviews | 非負整数 | 16行。そのまま表示 |
| summary.books_read | 非負整数 | 20行。そのまま表示 |
| summary.average_rating | 数値。0件時の内部値・型は未確定 | 25〜29行。>0ならnumber_format(..., 1)、それ以外は「-」 |
| rating_distribution | max()を呼べるCollection。キー0〜4、値は非負整数の5要素 | 43〜60行。キー+1が星数。0件区分も0で補完 |
| top_rated_books | count可能・反復可能な0始まりリスト。配列リストを推奨 | 69〜96行。各要素はid:int、title:string、author:string、rating:int |
| genre_ratings | 同上 | 106〜134行。各要素はid:int、name:string、count:int、average_rating:数値 |

書籍情報はReviewのbook、ジャンルID・名称はbook.genresから変換する。ratingは整数星を描くための表示値であり、代表評価の選択はPM回答後に確定する。ジャンル平均は小数第1位で表示される。

分布はmax() ?: 1を分母としゼロ除算を防ぐ。最頻区分が100%となる相対幅で、全レビュー比ではない。全0でも5要素を渡せば5区分を描画できるが、空Collectionではバー自体が描画されない。

TOP5のソート・重複排除・最大5件への制限はBladeが行わない。後続の集計側で整え、values()等で0始まりへ振り直す。表示順位は添字+1の連番で、同順位表示機構はない。

空リストでは高評価書籍に「4星以上の書籍がありません」、ジャンルに「ジャンルが設定された書籍のレビューがありません」を表示する。未実装を空データとして公開しない。リンク先はbooks.show・genres.show。

[共通ナビゲーション](../resources/views/layouts/navigation.blade.php)の38〜42行・127〜131行はPC／モバイルともRoute::has('reports.index')で導線を制御する。ルート追加が導線公開につながるため、#86で認証・全統計・リンクを揃えて確認する。

## 7. テスト設計とDB安全確認

| テストクラス | 件数 | 検証内容 |
|---|---:|---|
| [ReadingReportServiceTest](../tests/Feature/ReadingReportServiceTest.php) | 5 | 本人限定と登録者の区別、同一Serviceでの会員切替、同一書籍の複数レビューと評価、本人0件、書籍・複数ジャンル・未所属の先読みと内容 |
| [ReadingReportQueryEfficiencyTest](../tests/Feature/ReadingReportQueryEfficiencyTest.php) | 1 | 1冊2レビューから10冊20レビュー、各書籍2ジャンル。結果ID・投稿者・関連内容、取得SELECT数の増加なし、関連参照の追加SELECTなし |

SQL効率クラスのcreateMeasurementReviews()がFixtureを計測範囲外で生成する。measureReviewQueries()は接続のDispatcherをクローンし、QueryExecutedのSELECTを数え、取得直後と関連参照後を分ける。finallyで元のDispatcherを復元し、クエリログの有効・無効状態は変更しない。

共有ログに具体的な取得SELECT実測値はない。「件数増加で同数」「関連参照の追加0件」という合格条件と、出力されていない具体的な取得回数を区別する。固定の取得回数を測定結果として記載しない。

両クラスはRefreshDatabaseを使用し、beforeRefreshingDatabase()でtesting環境、MySQLドライバ、設定上のDB名testing、SELECT DATABASE()の実接続先testingを確認する。フックの失敗時はDB再構築へ進まない既存構成を維持する。

[phpunit.xml](../phpunit.xml)（21〜27行）の強制指定、[CreatesApplication](../tests/CreatesApplication.php)（19〜29行）の実接続先確認、[DatabaseConnectionTest](../tests/Feature/DatabaseConnectionTest.php)と併用する。DB安全確認テストを先行する段階検証を維持する。Service直接呼出しのテストをHTTP認証・画面描画の検証と混同しない。

## 8. テストクラス分割の判断記録

2026-11-26、STEP 07-Gのレビューを受け、ユーザーが取得機能とSQL効率の責務分離を承認した。STEP 07-HでSRP・保守性・自主的な行数目標を理由に分割した。正式な規約違反への修正ではない。

前PJのクラス200行・関数80行規約は参考情報。[MS10最終検証記録](ms10-final-verification.md)（178〜180行）もBookshelfへの正式適用を確定していない。

| 対象 | ファイル物理行数 | クラス宣言範囲 | クラス本体 | 最長メソッド（PHPDoc込み） | テスト数 |
|---|---:|---|---:|---:|---:|
| 分割前ServiceTest | 307 | 16〜307：292行 | 289 | 62 | 6 |
| 分割後ServiceTest | 192 | 15〜192：178行 | 175 | 62 | 5 |
| QueryEfficiencyTest | 149 | 16〜149：134行 | 131 | 51 | 1 |

物理行には空行・PHPDocを含む。クラス宣言範囲はclass宣言から最後の閉じ括弧まで両端を含み、クラス本体は外側の波括弧の行を除く。メソッドは宣言から閉じ括弧までを数え、直前PHPDoc込みの長さも確認した。規約自体の計数方法は未指定。

既存6テスト本文、Fixture、アサーション、期待結果、2つのSQL計測用ヘルパーとPHPDocは無変更で移管した。新クラスにも同一のDB安全確認を配置し、元クラスの不要なQueryExecuted importだけ削除。Service本体は不変。両クラスは自主目標の宣言範囲200行以内・メソッド80行以内を満たす。

## 9. 実行検証結果

検証日：2026-11-26。以下はユーザー実行・ChatGPTログレビューとして共有された記録であり、今回Codexの再実行結果ではない。検証版は1節の未コミット状態。今回の資料追加後もPHPコードを変更していない。

### 9-1. 分割前の検証履歴

| 項目 | 共有結果 |
|---|---|
| DB安全確認 | 1 passed、6 assertions、0.46秒 |
| 対象テスト | 6 passed、231 assertions、2.12秒 |
| 関連回帰 | 4クラス・18 passed、255 assertions、3.38秒 |
| 全体回帰 | 880件、879正常成功・Deprecation 1件、9954 assertions、43.37秒、失敗・エラー0 |
| Pint | 個別2ファイル・全体222ファイルPASS、自動整形なし |
| レポートルート | URI・名前付きルートとも未登録 |

上記実行検証の各終了コードは0。分割後の結果とは区別して保持する。

### 9-2. 分割後の最終検証（STEP 07-I）

| 段階 | 共有結果 | 終了コード |
|---|---|---|
| 07-I-1 | DatabaseConnectionTest：1 passed、6 assertions、0.35秒 | 0 |
| 07-I-2 | ServiceTest：5 passed、QueryEfficiencyTest：1 passed、計6 passed、231 assertions、2.71秒 | 0 |
| 07-I-3 | 全体880件、879正常成功・Deprecation 1件、9954 assertions、42.44秒、失敗・エラー・スキップ0 | 0 |
| 07-I-4 | 個別3ファイル・全体223ファイルPint PASS、スタイル違反0、自動整形なし | 個別・全体とも0 |
| 07-I-5 | 指定ブランチ・HEAD一致、新規3ファイルのみ、Serviceハッシュ一致、追跡済み差分なし | 下記の読取確認と区別 |

07-I-5ではService 24行・ServiceTest 192行・QueryEfficiencyTest 149行、合計365行を確認。新規3ファイルの全内容・個別差分を確認し、検証前後の変更ファイル一覧は一致した。提供Blade・ルート定義の差分なし。GET /reports・reports.indexは未登録で、route:listの各終了コードは0だった。

git diff --check HEADは終了コード0。diff --no-indexとdiff --no-index --checkは終了コード1であり、差分の存在と診断出力を併せて確認した結果、空白不備の指摘は認められなかった。すべてのコマンドが終了コード0だったとは扱わない。

### 9-3. ハッシュと資料作成時の保全確認

ServiceのSHA-256はSTEP 07-Hで記録し、07-I-5で一致を確認したとの共有記録に加え、STEP 08でも直接比較した。

| 対象 | SHA-256 |
|---|---|
| app/Services/ReadingReportService.php | 2a95e8d7373c96e64c06de34ab3b7c37425fafe84ee0b111af7b17ce61b19ace |
| tests/Feature/ReadingReportServiceTest.php | 829c5d6944d7b9e127b424dfc63958636e6ca6a2cfc7d857a7ae4b6e409f9279 |
| tests/Feature/ReadingReportQueryEfficiencyTest.php | 87c454254e7248348e42e9f0a8eb106e6e04fed73a9aa20a87bb55fb52af7394 |

STEP 08の作成開始・終了時に実装済み3ファイルのハッシュ一致を確認し、本資料だけを新規作成した。追跡済みファイルの差分なし、新規Markdownの個別差分・空白診断を確認した。テスト・Pint・route:list等は再実行していない。

### 9-4. 分割前後の比較と限界

対象テスト6件・231 assertions、全体880件・9954 assertionsは一致し、失敗・エラー0を維持。Pint対象はクラス分割により222から223へ1ファイル増えた。

実行時間は単発計測の参考値であり、差から性能改善・悪化を断定しない。個別・関連回帰・全体回帰は対象が重複するため件数・assertionsを合算しない。新しいカバレッジ値や具体的な取得SELECT数は今回の記録に含まれない。

## 10. 既知事象・保留事項

### 10-1. Deprecation

検出1件。共有記録の対象はTests\Unit\Models\BookTestの「登録者との多対一関連が定義されている」、Laravel\Sanctum\HasApiTokens。AGENTS.md v1.2の既知事象と整合する。

詳細メッセージは共有ログで省略されているため、発生箇所の完全一致を今回独立して確認したとは扱わない。依存関係・vendorは変更していない。

### 10-2. 行数規約・PM回答

前PJ規約のBookshelf、特にテストクラスへの正式適用範囲は未確認。今回の新規実装は自主目標としてクラス200行・メソッド80行以内。集計に関する5件のPM確認は5節の状態を継続する。

### 10-3. Issue #79との統合

2026-11-26に[PR #83](https://github.com/715OXY/bookshelf-app/pull/83)を確認し、Draft・open・未マージ。headはfeature/issue-79-integration-verification、cb5c07c842043ce18f47310b211abaadbf21bc81。出版日任意化の変更は今回のブランチへ取り込んでいない。

PR本文でもH089（必須マーク）・H090／関連H077（APIの出版日省略時処理）は回答待ちとしている。基準側の出版日NOT NULLと、先行ブランチ側のNULL許可を混同しない。

統合後に出版日NULL書籍のレビュー取得・後続集計・書籍詳細リンク・統合回帰を再確認する。今回のテストでNULL出版日を挿入した、統合を検証済み、とは記録しない。

### 10-4. 後続Issue・LMS

GitHubの#84〜#87本文で責務を確認した。LMSの責務変更反映は未確認。PM回答の原本との同期、Issue #84のCommit・Push・PR・最終承認は別工程で管理する。

## 11. 後続Issueへの引継ぎ

| 移管先 | 実装・確認条件 |
|---|---|
| #85 基本サマリー・評価分布 | 取得Serviceを再利用。PM確定後の単位・平均・複数投稿を反映し、5区分と0件時データ契約を検証する |
| #86 TOP5・画面接続 | 代表評価、ジャンル単位、副ソート、丸め、最大5件・5件未満・0件を確定後に実装。4統計完成後にGET /reports・reports.index・Controllerを接続する |
| #86 認証・画面確認 | auth:web等の既存機構、未認証/login誘導、ログイン後復帰、本人統計のみの表示、詳細リンク、PC／モバイル導線、描画込みN+1を確認。提供Blade変更禁止を維持する |
| #87 応用Seeder | シート9 D11:F12に従い登録者ランダム化、評価1〜5、指定の評価別コメント、各書籍2〜4件、ランダム投稿者を実装。既存Seeder・テスト・統計反映を照合する |
| #87 統合検証・資料 | レビュー追加・更新・削除後の再集計、認証・会員間分離・4統計・境界・詳細リンク、全体回帰・SQL効率・Pint・画面を確認し、PM回答と検証版を記録する |

Seederのランダム生成と、集計の境界条件を固定するテストデータは区別する。正式な生成要件を実装案で置換しない。Issue #79統合後の再確認は10-3節の条件を引き継ぐ。

## 12. Issue #84の完了状況

| 区分 | 状況 |
|---|---|
| 調査・設計 | 正式要件・既存実装の調査、PM確認事項整理、段階実装方針・Blade契約整理を実施済み |
| 取得基盤・テスト | 本人限定取得、先読み、取得機能・SQL効率テスト、責務分割を実施済み |
| 実行検証 | ユーザー実行記録で分割後の対象・全体回帰、Pint、ルート未登録、差分・ハッシュ確認を完了。証拠範囲は9節 |
| 資料 | STEP 08で本資料を作成。資料を含む最終レビュー・Issue完了承認はユーザー判断待ち |
| 未確定 | PM未確定集計、行数規約適用範囲、LMS反映状況 |
| 後続実装・検証 | 4統計、レポート固有のHTTP認証接続・Controller・画面、応用Seeder、Issue #79統合後確認、マイルストーン全体の統合検証 |
| Git工程 | ステージング・Commit・Push・Issue #84のPR作成・Mergeは未実施 |

Issue #84の承認済み範囲と、マイルストーン全体の完成・提出準備を区別する。既存認証機能そのものが未実装という意味ではない。ユーザー承認前に次のGit工程や後続実装へ進まない。

## 13. Issue #85の更新概要・根拠・承認区分

- 対象：[Issue #85「基本サマリー・評価分布の実装」](https://github.com/715OXY/bookshelf-app/issues/85)。更新日：2026-11-26。
- 作業ブランチ：feature/issue-85-reading-report-summary。HEAD：2bc85a8fd03cf979a466c3b2f63e12d4cbaf290f。
- 検証対象は上記HEADにService変更・新規テスト3ファイルを加えた未コミット状態。本資料の更新はその検証後に行う。
- 先行Issue #84・PR #88は、Issue #85の作業指示でClosed・Mergedと共有された。12節の未実施記録はIssue #84資料作成時の履歴として保持する。

正式要件の参照基準は2節の20261121版要件シート。シート3 E17:E20・E28:E30、シート5 D21:I21、シート7 C48:I48（読了冊数はH48）、シート9 D11:F12、シート11 D35、シート12 E43:J46をSTEP 03で確認した記録に基づく。今回の資料更新では原本を再確認していない。資料保存先の原本と開発リポジトリを区別する。

H008・H016・H057・H058は2節で確認された範囲に限定する。ランキングのH069・H070をレポートの正式仕様へ自動適用しない。H091〜H093の最新PM回答は未確認であり、「未回答」「承認済み」と断定しない。H094・H095の内容や登録状況も番号から推測しない。

2026-11-26のユーザー承認：STEP 04の方針Bにより、PM回答の最新状態は未確認のまま、承認済み暫定仕様で先行設計・実装する。STEP 05のService拡張案Aに、集計時の全SQL増分0件の必須検証と、入力・認証責務のPHPDoc明記を加えた詳細設計を採用した。Issue #84の取得基盤先行・画面公開延期方針は継続する。

PMの正式承認とユーザーの暫定仕様承認は別である。PM回答取得後は出典・差分・影響を記録し、独断で仕様を書き換えず、必要な修正・再検証を行う。正式仕様適合の最終判定およびIssue Closeは整合確認まで保留する。

## 14. Issue #85の集計仕様・管理ID

| ID | 実装する仕様 | 根拠・区分 |
|---|---|---|
| S01 | 指定会員本人の全レビュー | 既存本人限定取得契約・認証会員の選定は呼出側 |
| S02 | 同一書籍への複数レビューも総数へ個別計上 | ユーザー承認済み暫定仕様、最新PM回答未確認 |
| S03 | book_idの重複を排除した読了冊数 | 正式要件：シート7 H48 |
| S04 | 本人の全レビューの算術平均 | ユーザー承認済み暫定仕様、最新PM回答未確認 |
| S05 | 平均は常にfloat | ユーザー承認済み実装方針・内部データ契約 |
| S06 | 集計内で中間丸めを行わない | ユーザー承認済み暫定仕様、最新PM回答未確認 |
| S07 | 0件平均は0.0 | 承認済み内部代替値。平均未定義を表し、有効な評価点ではない |
| S08 | 各レビューを評価別件数へ個別計上 | ユーザー承認済み暫定仕様、最新PM回答未確認 |
| S09 | 星1〜5の5区分を保持し欠損を整数0で補完 | 表示要件・提供Bladeとのデータ契約 |
| S10 | 整数キー0〜4のSupport Collection | 提供Bladeとのデータ契約 |
| S11 | 分布合計とレビュー総数を一致させる | 採用した計上単位間の整合条件 |
| S12 | #85では画面未公開、#86でTOP5と合わせて接続 | ユーザー承認済み段階実装方針 |

同一会員・同一書籍への複数レビュー許可は正式要件とH008に基づく。許可される投稿と、それを各統計でどう計上するかの承認区分を混同しない。

## 15. Issue #85のService設計・部分集計契約

[ReadingReportService](../app/Services/ReadingReportService.php)を今回直接確認した。既存getReviewsFor(User $user): Collection（19〜24行）は、本人レビューとbook.genresを取得する実装・PHPDoc・契約を維持する。

| メソッド | 可視性・戻り値 | 責務・現行行番号 |
|---|---|---|
| getReviewsFor(User $user) | public、Eloquent Collection<int, Review> | 本人限定取得・先読み。19〜24行 |
| getBasicStats(Collection $reviews) | public、array | 基本サマリーと分布の部分結果。26〜44行にPHPDoc・実装 |
| buildSummary(Collection $reviews) | private、array | count、book_idのpluck・unique・count、avgとfloat cast。46〜60行 |
| buildRatingDistribution(Collection $reviews) | private、SupportCollection<int, int> | ratingのpluck・countBy、星1〜5をmapし欠損0、values。62〜75行 |

入力はgetReviewsFor()で取得した指定会員本人の全レビュー。対象会員の選定と本人限定取得は呼出側・取得基盤の責務であり、getBasicStats()はHTTP認証・会員の再選別を行わない。会員混在の入力は契約違反である。

取得済みのbook_id・ratingだけを使い、レビューの再取得、DB再集計、遅延読み込みを行わない。入力Collection・Modelを変更せず、Serviceに会員別集計状態を保持しない。出版日を参照しない。評価1〜5のDB制約とReviewのinteger castを前提とし、無効値の黙示除外・補正を加えない。

戻り値は以下の部分集計契約であり、TOP5のプレースホルダーや完全な$statsを返さない。

```php
array{
    summary: array{
        total_reviews: int,
        books_read: int,
        average_rating: float
    },
    rating_distribution: SupportCollection<int, int>
}
```

本人が書籍Aへ評価5・1、書籍Bへ評価4を投稿した場合、total_reviews=3、books_read=2、average_rating=10 / 3、分布=[1, 0, 0, 1, 1]。他会員による書籍Bへの評価2は取得基盤で対象外となる。

0件時はtotal_reviews=0、books_read=0、average_rating=0.0、分布=[0, 0, 0, 0, 0]。平均は整数相当でもfloat、分布のキーは整数0〜4、値は整数5要素とする。

平均の小数第1位整形・0件時の「-」表示・分布バー計算は6節の提供Bladeの責務。今回のIssueでは画面へ接続せず、画面描画の実行検証も行っていない。

## 16. Issue #85のテスト設計・SQL計測・DB安全性

以下3ファイルを今回直接確認した。新規テストは合計11件。

| クラス・ファイル | 件数 | 検証責務 |
|---|---:|---|
| [ReadingReportBasicStatsTest](../tests/Unit/Services/ReadingReportBasicStatsTest.php) | 7 | 総数と冊数、丸め防止、float、星別順序・整数件数、欠損0と合計一致、0件、入力Collection・Modelの非破壊性 |
| [ReadingReportBasicStatsIntegrationTest](../tests/Feature/ReadingReportBasicStatsIntegrationTest.php) | 3 | 本人限定と登録者・ジャンル所属の区別、同一Serviceでの会員切替、追加・更新・削除後の再取得と再集計 |
| [ReadingReportBasicStatsQueryEfficiencyTest](../tests/Feature/ReadingReportBasicStatsQueryEfficiencyTest.php) | 1 | 1冊2レビュー→10冊20レビュー、取得のみと取得＋集計の比較、集計時のSELECT・全SQL増分0、件数増加で取得SELECT数増加なし |

UnitはPHPUnit\Framework\TestCaseを直接継承し、new ReviewとEloquent Collectionを使う。DB・Factory・Laravelアプリ起動に依存しない。非連続キー、モデル同一性、属性・original・関連状態を比較し、privateメソッドを直接呼び出さない。平均のfloat型検証と誤差1.0E-12の数値比較を分ける。S02・S04・S06・S08の期待値は暫定仕様への適合を検証する。

Integrationは固定評価・明示した投稿者と書籍を使う。BookFactoryの自動ジャンル付与を未所属Fixtureで解除する。変更後の再計算は[5]→[5,1]→[3,1]→[1]→[]の各段階で再取得する。HTTPによるレビュー操作・認証・表示までの検証は後続Issueへ引き継ぐ。

SQL効率テストのmeasureQueries()（100〜146行）は、特定したDB接続のDispatcherをcloneし、QueryExecutedで全SQLとSELECTを区別して数える。User・Review取得クエリ・Book・Genreの接続と一致することを確認する。Fixture生成・安全確認SQLは計測外で、取得直後（127〜128行）と集計直後（129〜131行）を区切る。

少数・増加後とも、取得SELECT数>0、集計追加SELECT=0、集計追加全SQL=0、取得＋集計のSELECT・全SQL数が取得のみと一致することを必須検証する。結果ID・投稿者・集計内容も照合する。取得SQL数の絶対値は固定せず、具体的な実測回数を推測しない。

計測対象はテストで特定した接続である。任意の別DB接続を含む全アプリケーションのSQLを監視したという保証ではない。finally（143〜145行）で元のDispatcherを復元し、クエリログの状態を変更しない。

新規Feature 2クラスはRefreshDatabaseを使用し、beforeRefreshingDatabase()でtesting環境、MySQL、設定上のDB名testing、SELECT DATABASE()による実DB名testingを確認する。既存フックと同様、失敗時にDB再構築へ進まない。phpunit.xml・CreatesApplication・DatabaseConnectionTest・既存テストは無変更。今回の資料更新でDB接続や安全確認SQLを実行していない。

## 17. Issue #85の品質検証記録

出典：2026-11-26のIssue #85 STEP 08作業指示でユーザーから共有された検証記録。今回Codexが再実行した結果ではなく、詳細ログを新たに独立取得したものでもない。検証版は13節の未コミットPHP成果物。本資料更新後もPHPを変更しない。

### 17-1. STEP 07-A〜Eの初回検証

| 対象 | 共有された実績 |
|---|---|
| DB安全確認 | 1 passed、6 assertions |
| 新規Unit | 7 passed、34 assertions |
| 新規Feature | 4 passed、340 assertions |
| Issue #84回帰 | 6 passed、231 assertions |
| 関連回帰 | 18 passed、255 assertions |
| PHPUnit全体 | 890 passed、1 deprecated、10328 assertions、43.30秒、終了コード0 |

### 17-2. Pint初回指摘と最小修正

STEP 07-Fは対象4ファイルにスタイル指摘2件、終了コード1。全体Pintは未実行だった。STEP 07-F-1で新規テストのphp_unit_method_casingによる命名指摘と整理した。

| 対象 | 修正前 | 修正後 |
|---|---|---|
| Unit 99行 | test_集計前後で入力Collectionとモデルを変更しない | test_集計前後で入力コレクションとモデルを変更しない |
| SQL効率 36行 | test_取得済みレビューの集計でSQLを追加せず取得集計全体でも再取得しない | test_取得済みレビューの集計で追加クエリを発行せず取得集計全体でも再取得しない |

STEP 07-F-2で各宣言1行のみ変更。共有された最終確認記録では旧名称復元SHA-256でその他の内容の一致を確認済み。CodexのF-2作業時にも修正前データとのメモリ比較で各1行以外の一致を確認した。本番実装、テスト本体、Fixture、Assertions、DB安全機構は無変更で、テスト数7・3・1、物理行数138・131・147を維持した。

### 17-3. 修正後の最終検証

| 段階 | 共有された実績 | 終了コード |
|---|---|---|
| 07-F-3 | 修正対象2ファイルPint PASS。Unit 7 passed・34 assertions、DB安全1 passed・6 assertions、新規Feature 4 passed・340 assertions。新規11テスト合計374 assertions | 各0 |
| 07-F-4 | 総数891、890 passed・1 deprecated、Failed・Errors 0、10328 assertions、41.57秒 | 0 |
| 07-F-5 | 対象4ファイルPint PASS、全体226ファイルPASS、スタイル指摘0 | 各0 |
| 07-G | route:list --path=reports・--name=reportsとも該当なし。ルート・Controller・提供Bladeの差分なし | 各0 |
| 07-H | 最終コードレビューR01〜R15の15項目PASS。変更4ファイル、追加468行・削除0行、総物理行数492。既存コード・DB安全機構の差分なし。Diff Check・新規3ファイル個別空白診断に指摘なし、ステージ済み変更なし、成果物・既存資料・AGENTS.md保全 | 個別の未提示値は補完しない |

上記共有記録に基づきSTEP 07の技術的品質検証は完了と記録する。資料更新後の最終レビュー、正式仕様適合、Issue完了承認とは区別する。個別・関連・全体回帰は重複するため実績を合算しない。実行時間は単発参考値で性能差を断定しない。カバレッジや取得SELECT数の新しい数値は記録にない。

### 17-4. 既知Deprecationと保証の限界

検出1件はTests\Unit\Models\BookTestの「登録者との多対一関連が定義されている」、表示された発生元はLaravel\Sanctum\HasApiTokens…。AGENTS.md管理のSanctum 3.3.3・暗黙的nullable型宣言の既知事象と整合する。省略表示のためメッセージ全文の照合は未実施。新規Deprecation発生を示す証拠はない。依存関係・vendorは変更していない。

## 18. Issue #85成果物の保全・資料更新の検証範囲

| ファイル | 資料更新前後で保全するSHA-256 |
|---|---|
| app/Services/ReadingReportService.php | 9006f0fdc073ff5a53e58f40da86cf645345f17cc436e26ec1d4e4ae7da45951 |
| tests/Unit/Services/ReadingReportBasicStatsTest.php | 9637430d481b5a16a232e82e1e0679332dad7b8c2946bf8ed932e24149c9236e |
| tests/Feature/ReadingReportBasicStatsIntegrationTest.php | 8441e83a962b072e9001726be07be34edb3bcdc12f2e775016b0e0087d8aae89 |
| tests/Feature/ReadingReportBasicStatsQueryEfficiencyTest.php | 7f29bd22cba13d18368708af65ad5b02cf32e785d1f94a792a7eca8ccebace33 |
| tests/Feature/ReadingReportServiceTest.php | 829c5d6944d7b9e127b424dfc63958636e6ca6a2cfc7d857a7ae4b6e409f9279 |
| tests/Feature/ReadingReportQueryEfficiencyTest.php | 87c454254e7248348e42e9f0a8eb106e6e04fed73a9aa20a87bb55fb52af7394 |
| AGENTS.md | 5d34dafe35a2dde4ae67f0e8e7c581670939731269f8f785e756afff80bb2ffe |

更新前の本資料は266行、SHA-256=b578043fe3245444cdeb3e2cf4fdb69481486e1b730bd1b17e50d9bda91c55b0。今回の変更は本資料だけとし、1〜12節の本文を保持して案内と13〜19節を追加する。更新後の本資料のハッシュ・行数・差分、上記7ファイルの照合結果はSTEP 08完了報告に記録する。

今回はGit状態・差分・空白診断・ステージ済み差分・ハッシュを読み取り確認する。PHPUnit・Pint・route:list・DB操作を再実行せず、Git参照・インデックス・GitHubを変更しない。資料を含む最終レビューは別工程とする。

## 19. 残存課題・Issue #86／#87への引継ぎ

- H091〜H093および丸め・0件・TOP5の最新PM回答を確認し、暫定仕様との差分・影響を整理する。正式仕様適合とIssue Closeは整合確認まで保留。
- #86ではgetReviewsFor()で取得した同じCollectionとgetBasicStats()を再利用し、高評価書籍・ジャンル傾向TOP5を実装して4統計を統合する。認証済み本人の選定、Controller・Route・提供Blade接続、本人限定性・認証・表示・リンク・導線・描画込みSQL効率を確認する。提供Blade変更禁止を維持する。
- #87ではシート9 D11:F12に基づく発展機能用Seederと、レビュー変更後を含むマイ読書レポート全体の統合・回帰検証・資料整備を行う。
- #79／PR #83の保留事項との統合確認を残す。出版日NULL許可・API省略時処理等は10-3節の履歴を踏まえ、統合後に再確認する。今回その変更を取り込まず、NULL出版日ケースの検証済みとは扱わない。
- #79のローカルfeature/issue-79-integration-verificationおよびoriginのリモート追跡参照は、今回ともにcb5c07c842043ce18f47310b211abaadbf21bc81と読み取り確認した。fetchやGitHub最新状態の直接確認はしていない。
- Issue #85のコミット・プッシュ・PR作成・マージ・Issue Closeは未実施。PM整合確認前の管理にはDraft PRを候補とするが、今回作成しない。
- 後続Issueの設計・実装は今回開始しない。技術的品質検証完了と正式仕様・マイルストーン完成を区別し、資料レビューとユーザーの次工程指示を待つ。

## 20. Issue #86の目的・対象範囲・根拠資料

- 対象：[Issue #86「高評価書籍・ジャンル別評価傾向TOP5の実装」](https://github.com/715OXY/bookshelf-app/issues/86)。資料更新日：2026-11-28。
- 作業ブランチ：feature/issue-86-reading-report-top5。基準HEAD：855c2dcb8ce21c462a17ea05c39b7388efea3615（Issue #85の確定コミット）。
- 対象：両TOP5、4統計の統合、Controller・認証ルート・既存Blade接続と対応テスト。応用Seederは#87へ移管する。
- 1〜12節は#84、13〜19節は#85の履歴として保持する。過去の「画面未公開」・未コミット・行番号・ハッシュを現在の状態に上書きしない。#86では4統計が揃い、GET /reportsを接続済みである。
- 出典区分：現行コードの事実と、STEP 07-Jの静的レビュー、STEP 08指示で共有された先行実行結果・ChatGPT最終確認を区別する。今回Codexは実行検証を再実施していない。

### 20-1. 正式要件・PM回答・承認区分

正式資料はプロジェクト資料保存先の「最新版_奥島 聖吾さん_新模擬案件_Bookshelf_要件シート_20261121.xlsx」。開発リポジトリとは別の原本であり、STEP 07-Jで直接確認した記録に基づく。今回のSTEP 08では原本の再読・変更・複製を行っていない。

| 正式資料の出典 | 確認済みの要件 |
|---|---|
| シート3「開発プロセス」E17:E20・E28:E30 | PSR・命名、Pint、Eager Loading、ControllerとService等の責務分離、型宣言・PHPDoc・Collection活用 |
| シート5「画面設計」D21:I21 | GET /reports、認証必須、ログイン会員本人の統計 |
| シート7「機能要件」C48:I48 | 基本サマリー・評価分布・両TOP5。読了冊数はユニーク書籍数。高評価は4以上・評価降順・最大5件。ジャンル平均・件数と最大5件。詳細リンク |
| シート9「シーディング要件」D11:F12 | 書籍登録者・レビュー投稿者の割当、評価・コメント・生成件数。#87の根拠 |
| シート11「データ要件」D35 | 同一会員・同一書籍への複数レビューを許可 |
| シート12「テーブル仕様書」E43:J46 | レビューの外部キー、評価カラムと1〜5の制約 |

ヒアリングシートH008（行10 J:L）は複数レビューを許可する明示回答。H016（行18 J:L）は安全な同一アプリの元GETへのログイン後復帰方針を承認する。これらをレポートの代表評価・集計単位・副ソートへの個別承認とは扱わない。

H091〜H095等の最新回答は、STEP 07-Jで確認した原本から確認できていない。現在の未回答・未登録とは断定せず、回答番号から質問内容を推測しない。以下では、正式要件、PM明示回答、ユーザー承認済み暫定仕様、内部データ契約、正式回答の確認待ちを分ける。ランキング等の他機能の回答で不足を補完しない。

## 21. TOP5集計の承認済み暫定仕様

> 本節は旧暫定仕様の履歴。T05の「書籍ID昇順」はH094の正式条件で置き換え済み。現在の仕様は28-1・28-2節を参照する。

以下はSTEP 07-Jで実装整合を確認したT01〜T15。ユーザーの暫定仕様承認をPMの正式仕様承認へ読み替えない。基本統計・評価分布のS01〜S11は14節を再利用する。

| ID | 採用した仕様 | 根拠・承認区分 |
|---|---|---|
| T01 | 認証会員本人の全レビューを対象とする | 正式要件の本人限定。認証・対象会員選定はController、取得はService |
| T02 | 代表評価4以上の書籍を抽出する | 4以上は正式要件。代表評価で判定する詳細は暫定 |
| T03 | 同一書籍への本人の複数レビューの最高評価を代表値とする | ユーザー承認済み暫定仕様、PM確認待ち |
| T04 | 書籍ID単位で1件へ集約する | 複数レビュー許可と集約方法は別。集約方法は暫定 |
| T05 | 代表評価降順、書籍IDの数値昇順 | 評価降順は正式要件。ID副ソートは暫定。5節の旧提案を現行仕様と混同しない |
| T06 | 高評価書籍は最大5件 | 正式要件 |
| T07 | 各レビューを所属する各ジャンルへ1件ずつ計上する | ユーザー承認済み暫定仕様。複数所属ではそれぞれに計上 |
| T08 | ジャンル件数は書籍数ではなくレビュー件数 | ユーザー承認済み暫定仕様、PM確認待ち |
| T09 | ジャンル平均は対象レビュー評価の算術平均 | 平均表示は正式要件。対象単位・計算詳細は暫定 |
| T10 | 平均降順、レビュー件数降順、ジャンルIDの数値昇順 | 平均を優先する表示方針。詳細な順位規則・副ソートは暫定、PM確認待ち |
| T11 | ジャンル別評価傾向は最大5件 | 正式要件 |
| T12 | 未所属書籍はジャンル集計だけ対象外。基本統計・分布・高評価書籍には含める | ユーザー承認済み暫定仕様 |
| T13 | 両TOP5の対象0件は空配列、5件未満は実件数のみ返す | 承認済み空状態方針・提供Bladeとの内部契約。架空データで補完しない |
| T14 | 代表評価int、ジャンル平均float。順位決定前の中間丸めなし | 型は内部契約。丸め詳細は暫定、PM確認待ち |
| T15 | 提供Bladeへ完全な4統計を渡す | 4統計は正式要件。キー・型は内部データ契約 |

ジャンル件数の合計は複数所属により総レビュー数を上回り得る。表示順位は同評価でも連番とし、平均は未丸め値で順位を決めてから提供Bladeで小数1桁に整形する。正式回答と異なる場合は、差分・影響を記録し、承認後に修正・再検証する。

## 22. 実装設計・責務分離・データ契約

> 本節の実装行番号・規模はSTEP 08時点。H094反映後の実装と公開契約は28-3節を参照する。

### 22-1. 取得と集計

[ReadingReportService](../app/Services/ReadingReportService.php)をSTEP 08でも直接確認した。型宣言・主要PHPDoc・配列形状を持ち、会員別状態を保持しない。

| メソッド | 戻り値・実装行 | 責務 |
|---|---|---|
| getReviewsFor(User $user) | Eloquent Collection<int, Review>、20〜25行 | User::reviews()起点でDBクエリ段階から投稿者を限定し、with('book.genres')で先読み |
| getBasicStats(Collection $reviews) | array、39〜45行 | #85の基本統計・分布の部分契約を維持 |
| getStats(Collection $reviews) | array、61〜68行 | 同一入力でgetBasicStatsと両TOP5を各1回実行し、4統計を統合 |
| buildTopRatedBooks(Collection $reviews) | private、list<array>、109〜130行 | toBase・groupBy・map・max・filter・sort・take・valuesで書籍集約 |
| buildGenreRatings(Collection $reviews) | private、list<array>、141〜167行 | flatMapで各所属へ展開し、groupBy・count・avg・sort・take・valuesで集計 |

getStatsの事前条件は、getReviewsForで取得した指定会員本人の全レビューであり、bookとbook.genresが先読み済みであること。認証・対象会員選定は呼出側、本人限定取得は取得基盤の責務。混在Collectionを独自に再認可・再選別するAPIではない。

取得時に重複排除・評価制限・書籍登録者制限を行わない。本人が他会員登録本へ投稿したレビューを含み、本人登録本への他会員投稿は含めない。集計は取得済み属性・getRelationによる関連を使用し、追加SQL・遅延ロード・再取得を行わない。入力Collection・Modelを変更せず、出版日を参照しない。

### 22-2. Controller・Route・既存認証との接続

[ReadingReportController::index](../app/Http/Controllers/ReadingReportController.php)（16〜27行）はRequestとReadingReportServiceを受け取り、Request::user()から本人を特定する。getReviewsForとgetStatsを各1回呼び出し、View型でreports.indexへstatsを渡す。外部入力のuser_id・user・member_idを対象選定に使わず、Controller内に集計を重複実装しない。

[routes/web.php](../routes/web.php)（23〜25行）の既存auth:webグループへGET /reports、reports.indexを追加した。通常HTMLのゲストは既存[Authenticate](../app/Http/Middleware/Authenticate.php)によりログインへ誘導し、既存[LoginResponse](../app/Http/Responses/Auth/LoginResponse.php)の安全なintended復帰を利用する。Service単体でHTTP認証を保証するという意味ではない。

[既存ナビゲーション](../resources/views/layouts/navigation.blade.php)（38〜42・127〜131行）はRoute::hasによりPC・モバイル領域へ導線を表示し、reports.*でactive判定する。Bladeを変更せず、ルート追加で接続した。詳細リンクはbooks.show・genres.show。

### 22-3. 提供Bladeへの完全な4統計契約

[提供Blade](../resources/views/reports/index.blade.php)へstats配列を渡す。未完成統計のプレースホルダーではなく実データの集計結果である。

| キー | 型・必須内容 |
|---|---|
| summary | array{total_reviews:int, books_read:int, average_rating:float} |
| rating_distribution | Illuminate\Support\Collection<int, int>。キー0〜4、星1〜5に対応する整数件数5要素 |
| top_rated_books | 0始まりlist<array{id:int, title:string, author:string, rating:int}> |
| genre_ratings | 0始まりlist<array{id:int, name:string, count:int, average_rating:float}> |

全レビュー0件の内部値はsummaryが0・0・0.0、分布が[0,0,0,0,0]、両TOP5が[]。平均の0.0は未定義を表す内部代替値で、有効な評価ではない。画面では平均を「-」、分布全5区分を0件、両TOP5をそれぞれ既存の空状態メッセージで表示する。片側だけ空の場合も独立に扱う。

Bladeの横棒は最大件数を基準とし、max() ?: 1でゼロ除算を防止する（43〜60行）。TOP5順位は添字+1。書籍は題名・著者・整数星、ジャンルは名称・レビュー件数・小数1桁平均を表示する（69〜134行）。提供Bladeは変更していない。

### 22-4. 資料更新前の実装規模

STEP 07-Jで確認したHEADとの差分。未追跡ファイルも含む。本資料の追記分は含めない。

| ファイル | 区分 | 総物理行数 | 追加／削除 |
|---|---|---:|---:|
| app/Services/ReadingReportService.php | 本番・既存変更 | 168 | 92／0 |
| routes/web.php | 本番・既存変更 | 107 | 4／0 |
| app/Http/Controllers/ReadingReportController.php | 本番・新規 | 28 | 28／0 |
| tests/Unit/Services/ReadingReportTopRatedBooksTest.php | Unit・新規 | 109 | 109／0 |
| tests/Unit/Services/ReadingReportGenreRatingsTest.php | Unit・新規 | 141 | 141／0 |
| tests/Unit/Services/ReadingReportStatsContractTest.php | Unit・新規 | 175 | 175／0 |
| tests/Feature/ReadingReportStatsIntegrationTest.php | Feature・新規 | 176 | 176／0 |
| tests/Feature/ReadingReportAuthenticationTest.php | Feature・新規 | 124 | 124／0 |
| tests/Feature/ReadingReportScreenTest.php | Feature・新規 | 288 | 288／0 |
| tests/Feature/ReadingReportNavigationTest.php | Feature・新規 | 85 | 85／0 |
| tests/Feature/ReadingReportStatsQueryEfficiencyTest.php | Feature・新規 | 186 | 186／0 |
| tests/Feature/ReadingReportScreenQueryEfficiencyTest.php | Feature・新規 | 202 | 202／0 |

既存変更2・新規10の計12ファイル、追加1,610行・削除0行、総物理行数1,789行。本番3ファイルの追加124行、テスト9ファイルの追加1,486行。物理行数は空行・PHPDocを含む。

## 23. Issue #86のテスト設計・検証実績

> 本節の30テスト・921ケース等は旧暫定仕様の実績。正式仕様反映後の33テスト・全体969ケース等は28-4・28-5節を参照する。

### 23-1. 新規30テストの責務

以下はtests/Unit/Servicesおよびtests/Featureに配置した9クラス。既存17テストと関連機能回帰を新規30件へ重複計上しない。

| クラス | 件数 | 主な検証 |
|---|---:|---|
| ReadingReportTopRatedBooksTest | 5 | 最高評価・4以上・重複排除、数値ID順、入力順非依存、0・1・4・5・6件 |
| ReadingReportGenreRatingsTest | 6 | 複数所属、レビュー単位、未所属、未丸め平均・件数・ID副ソート、件数境界 |
| ReadingReportStatsContractTest | 3 | 4統計キー・型、既存基本統計との一致、非破壊性、全空・片側空 |
| ReadingReportStatsIntegrationTest | 3 | 本人限定・書籍登録者との区別、会員切替、追加・更新・削除後の再集計 |
| ReadingReportAuthenticationTest | 3 | ゲスト拒否、外部会員指定の無効化、正式ログイン後復帰 |
| ReadingReportScreenTest | 6 | 完全契約、値・横棒・順位・星・詳細リンク、全空・片側空 |
| ReadingReportNavigationTest | 2 | 会員／ゲストの両ナビ、active表示、GETルートと認証保護 |
| ReadingReportStatsQueryEfficiencyTest | 1 | Q01：取得・集計のSQL効率と結果 |
| ReadingReportScreenQueryEfficiencyTest | 1 | Q02：HTTP描画を含むSQL効率と結果・DOM |

Unit計14件・Feature計16件。UnitはPHPUnitのTestCaseと未保存Model・関連から構成し、DB・Factory・Laravelアプリ起動不要。公開メソッド経由で固定値や独立した数値を比較し、privateメソッドを直接検証しない。型・境界・副ソートに加え、入力キー・属性・original・関連・モデル同一性を比較して非破壊性を確認する。

Featureは投稿者と登録者を交差させ、他会員に異なる件数・評価・ジャンルを持たせることで誤った絞り込み・混入を検出する。同一Serviceでの会員切替とレビュー変更後の再取得・再集計も対象。ナビ自動テストはPC・モバイルのHTML領域を確認し、モバイル実ブラウザの視覚検証を代替したとは扱わない。

### 23-2. SQL効率と保証の範囲

[Q01](../tests/Feature/ReadingReportStatsQueryEfficiencyTest.php)（32〜72行）は1冊2レビュー→5冊10レビュー→10冊20レビューを比較する。各書籍2ジャンル、評価5・4のFixture。取得のみ、取得済みCollectionの集計、取得+集計を分け、集計追加SELECT・全SQL=0、取得のみと取得+集計のSELECT・全SQL一致、増加前後の取得SQL件数一致を検証する。取得ID・投稿者・先読み・4統計も照合する。

[Q02](../tests/Feature/ReadingReportScreenQueryEfficiencyTest.php)（38〜73行）も同じ3段階の規模。同一会員・同一web認証を維持し、評価1・5、各書籍2ジャンルを使用する。各段階の準備GETは計測外。計測対象は実際のGET /reportsからHTML取得までで、HTTP処理・Blade描画を含む。SELECT・全SQL件数が増加しないことに加え、平均3.0・分布・代表評価5・TOP5の順位／件数／文字列／リンクを確認する。

両measureメソッド（Q01：154〜185行、Q02：170〜201行）はUser・reviews取得・Review・Book・Genreが同一の対象接続であることを確認し、DispatcherをcloneしてQueryExecutedを計測する。全SQLとSELECTを区別し、Dispatcher不在は計測開始前に失敗させる。Fixture生成・安全確認は計測外、finallyで元のDispatcherへ復元し、クエリログ状態は変更しない。

具体的な実測SQL絶対件数は共有記録にないため記載しない。有限のFixture規模・対象接続に対するクエリ件数検証であり、任意の別接続、任意データ量の速度・メモリ性能を保証するものではない。

### 23-3. DB安全機構

既存[phpunit.xml](../phpunit.xml)（21〜27行）はAPP_ENV・DB接続関連をforce指定し、[CreatesApplication](../tests/CreatesApplication.php)（19〜29行）はアプリ起動時にtesting環境・MySQL実接続先testingを確認する。新規Feature全6クラスもRefreshDatabaseのbeforeRefreshingDatabaseでtesting環境、MySQL、設定上DB名testing、SELECT DATABASE()の実DB名testingを確認し、安全確認失敗時はDB再構築へ進まない。

[DatabaseConnectionTest](../tests/Feature/DatabaseConnectionTest.php)の既存検証も維持する。STEP 08ではこれらを保全・静的参照したのみで、DB接続・SQL実行・テスト再実行を行っていない。

### 23-4. 先行工程の最終実行結果

出典はSTEP 08指示で共有された、ユーザー実行・ChatGPT確認済みの先行記録。STEP 07-Jは静的レビューのみ、今回のSTEP 08でも再実行していない。詳細ログを新たに取得した結果ではない。

| 項目 | 最終共有結果 |
|---|---|
| Issue #86新規テスト | 30件すべて合格 |
| PHPUnit全体 | 921件、920 passed・1 deprecated、12,075 assertions、46.28秒、終了コード0、失敗・エラーなし |
| DatabaseConnectionTest | 1 passed、6 assertions |
| Pint 1.30.4 | 対象12ファイルPASS、全体236ファイルPASS、終了コード0 |

個別・関連・全体回帰は重複するため合算しない。実行時間は単発参考値。カバレッジ率は未確認。既知Sanctum Deprecationは継続管理し、今回警告全文を新規取得・完全照合したとは扱わない。

## 24. 障害対応・検証差分の管理

| ID | 原因・不足 | 対応と現在の状態 |
|---|---|---|
| DEF-86-01 | 基本統計の平均評価XPathがジャンルの同名ラベルにも一致し、期待1件に対し3件取得 | 基本統計の領域へ限定。textAtの一致1件アサーションを維持。承認済み修正後の再検証合格、07-Jで現行コード確認済み |
| TD-86-01 | 両TOP5の片側空に関するHTTP画面検証が不足 | H08・H09を追加。契約・基本統計・分布・実データ／空文言・リンク・不要要素なしまで確認し解消 |
| TD-86-02 | Q01の中間規模が不足 | 5冊10レビューを補完。1・5・10冊の比較と結果確認を維持し解消 |
| TD-86-03 | Q02が承認済み評価1・5のFixtureと相違 | 評価1・5とし、平均3.0・分布・代表評価5・DOM期待値も整合させて解消 |
| TD-86-04 | 設計時IDと現行コードIDの対応差 | 下表で対応を記録。検証能力の欠落ではない。コードIDは変更せず、今回の資料整理で対応表作成を完了 |

根拠：ReadingReportScreenTestの62・87・154・195行のXPath、textAtの281〜287行、H08の135〜172行、H09の175〜213行。Q01の39行、Q02の95行と110〜161行。先行再検証結果と07-Jの静的レビューを区別して記録する。

### 24-1. TD-86-04：管理IDと実メソッドの対応

| 検証内容 | 設計時ID | 現行コードID | 現行メソッド・行 |
|---|---|---|---|
| ログイン後復帰 | H03 | H04 | ReadingReportAuthenticationTest::test_正式なログイン後に元の本人レポートへ復帰する、95行 |
| 外部会員ID無効化 | H04 | H03 | ReadingReportAuthenticationTest::test_外部の会員指定を無視して認証済み本人だけを集計する、54行 |
| ゲストのナビ | N01 | N02 | ReadingReportNavigationTest::test_ゲストの両ナビにも導線を表示し遷移先は認証で保護する、51行 |
| 会員のナビ | N02 | N01 | ReadingReportNavigationTest::test_会員の両ナビにレポートリンクを表示し現在地を示す、35行 |

今後の検証記録は設計IDと現行IDを取り違えずに参照する。本対応表を追加するためのテスト改名・ID変更・検証内容削減は行っていない。

## 25. CSS再生成・ブラウザ検証

> 本節は先行工程の履歴。正式仕様反映後のPCブラウザ結果と未検証条件は28-6節を参照する。今回のモバイル対象外をPMによる検証免除と解釈しない。

### 25-1. UI-86-01〜03の原因と対応

| ID | 症状 |
|---|---|
| UI-86-01 | 両TOP5の2位バッジが視認できない |
| UI-86-02 | 評価分布の縦方向余白不足 |
| UI-86-03 | 高評価書籍カード間隔・内部余白不足 |
| 追加確認 | 評価分布の横方向余白不足 |

原因は現行提供Bladeと旧生成済みCSSの不整合。bg-gray-400・space-y-3・p-3・mx-3が欠落していた。既存設定・既存依存関係のままREADMEに従い、./vendor/bin/sail npm run buildを1回実行したとの共有記録に基づく。Node.js v24.22.2、npm 12.2.2、Vite 7.3.7、Tailwind CSS 3.4.19。生成物更新日時は2026-11-27 16:09:47 JST（コマンド開始時刻の独立記録ではない）、ビルド1.08秒、終了コード0、警告・エラーなし。

| 生成物 | 先行工程で共有された結果 |
|---|---|
| 旧CSS app-ChJl-b-b.css | 37,929 bytes |
| 新CSS app-CQXkJoQy.css | 41,213 bytes、欠落4クラスを生成 |
| JS app-BPrTyeqd.js | 55,131 bytes、再生成前後で内容ハッシュ不変 |
| manifest.json | 331 bytes、新CSSを参照 |

再生成後のユーザーPCブラウザ再検証は15/15 PASSで、UI-86-01〜03は解消確定。本番コード・提供Blade・設定・依存パッケージの変更による対応ではない。今回再ビルド・HTTPアクセス・ブラウザ再検証は行っていない。

public/buildはGit除外対象で生成物をコミットしない。public/hotは不在。提出前の新規取得環境ではREADMEに従うビルドの再現確認が必要。

### 25-2. ブラウザ検証の最終共有記録

| 段階 | 対象 | 結果 |
|---|---|---|
| 07-I-1 | ルート・Middleware・Controller | 13/13 PASS |
| 07-I-2 | ゲストアクセス・ログイン後復帰 | 9/9 PASS |
| 07-I-3 | アセット再生成後のPC表示・詳細リンク | 15/15 PASS |
| 07-I-4 | モバイル実ブラウザ | SKIP |
| 07-I-5 | 本人限定性・空状態 | 9/9 PASS |
| 07-I-6 | 成果物保全 | 12/12 PASS |

ブラウザ操作の最終確認は9+15+9=33項目すべて合格。ルート確認13項目・保全12項目をブラウザ操作件数へ重複計上しない。07-I-5では異なる既存会員の統計、レビュー0件、高評価書籍4件の表示を確認したとのユーザー報告に基づく。

モバイルは、PM確認済みで必須検証ではないとのユーザー報告に基づき対象外とした。PM回答原文・回答番号・回答日は直接未確認であり、モバイル実機・エミュレーション検証を実施済みとは記載しない。モバイル領域の自動テストは維持する。操作報告と自動テストの保証を区別し、個人情報・認証情報・Cookie等は記録しない。

## 26. 最終品質判定・成果物保全

> 本節の判定・保全値はSTEP 07〜08時点。最新の検証・保全記録は28-5〜28-7節、Issueの現在の進行状態は28-8節を参照する。

### 26-1. STEP 07の判定と保守性

STEP 07-Jの最終レビューをChatGPTが確認したとのSTEP 08指示に基づき、技術品質A／合格、総合品質B／条件付き合格、修正必須0件、STEP 07完了、STEP 08移行可能と記録する。FQ01〜FQ16は全項目合格との共有判定であり、FQ12・FQ16は残存事項の特定・引継ぎ管理に対する合格。正式仕様確定や残存事項自体の解消を意味しない。FQ各項目の未提示本文を創作しない。

ReadingReportScreenTestはファイル288行、クラス宣言〜最終閉じ括弧272行、全メソッド12件（テスト6件）、最長メソッド39行。計数は空行・範囲内コメントを含み、メソッド直前PHPDocはメソッド行数に含めない。クラス200行・メソッド80行は自主目安であり正式要件の上限ではない。

画面契約という単一責務にまとまり、Fixture・契約・DOMの補助メソッドを利用しているため現状維持を採用する。認証・ナビ・SQLは別クラスに分離済み。将来ケース増加時の分割は任意改善とし、現時点で分割・リファクタリングしない。技術品質の合格を正式要件適合・Issue Close承認と同一視しない。

### 26-2. 確定成果物と今回の保全方針

07-I-6・07-Jで従来のソース・テスト・資料等31ファイルとアセット3ファイル、計34ファイルの確定SHA-256一致を確認済み。今回のSTEP 08開始時も、07-Jの過去確定基準を再利用して34/34一致を確認した。現在値を過去基準の代用にしていない。

| アセット | 確定SHA-256 |
|---|---|
| public/build/manifest.json | ca69731f67103dd8f0b6d9d8646bb62a6d398d866f682e56016e0b57a722a210 |
| public/build/assets/app-CQXkJoQy.css | c644116b75ecb7c09856fde6c5421798d97734104434b053a0e2dc2896e36645 |
| public/build/assets/app-BPrTyeqd.js | 7e78ff3dd12902ff81848d47c5e9ff53fb398109cd8070d18087b5e754fe1ac4 |

07-Jでは提供Blade36ファイル、設定・依存定義、DB安全関連、AGENTS.mdの保全も確認した。今回も提供Blade36ファイル、README、依存定義・ロック・フロント設定等を追加照合対象とする。全node_modulesの内容を照合したという保証ではない。

STEP 08は本資料末尾への追記だけを許可し、既存部分を末尾改行までバイト単位で保全する。更新前の本資料の確定SHA-256はc727309e16b3adcc2f3310e1404ac0e5604e3606fcf5011e2ed2cab8447becd7。資料以外の33ファイルは従来基準を維持し、本資料だけの新ハッシュを作業報告で更新後保全基準案として示す。自己参照になる更新後ハッシュは本資料へ埋め込まない。新基準はChatGPTレビュー完了前に確定扱いしない。

資料更新後の差分・空白診断・既存バイト保全・ハッシュ・Git状態の実測結果はSTEP 08完了報告を参照する。テスト・Pint・artisan・DB操作・ビルド・HTTP検証を再実行せず、コード・設定・Blade・アセット・Git参照を変更しない。ステージング・Commit・Push・PR操作も実施しない。

## 27. 残存課題・後続Issueへの引継ぎ

> 本節はSTEP 08時点の保留事項を保持する。PM正式確認・#85完了・main統合回帰の解消状況と、継続する#87等の課題は28-1・28-8節を参照する。

| 区分 | 引継ぎ内容・完了判断 |
|---|---|
| #85正式確認 | 基本統計・評価分布の計上単位、平均の対象・丸め・0件時表示等。14節の暫定区分を維持し、最新正式回答と照合する |
| #86正式確認 | 代表評価、複数レビュー集約、ジャンル計上単位・未所属、順位副ソート、丸め等。21節との差分・影響を記録し、承認後に修正・再検証 |
| 依存ブランチ方式 | #84はマージ済み、#85はPR #89をDraft管理とのユーザー共有状況。#86は#85コミットを基準とする承認済み方式。#85マージ後に#86のPRベース・コミット関係を再確認 |
| #79統合 | 別作業の保留変更を取り込まない。出版日NULL関連が正式承認・統合された場合は取得・4統計・詳細リンク・回帰を再確認。現状でNULL出版日ケース検証済みとはしない |
| #87 | シート9 D11:F12に基づく発展機能用Seeder、本人限定性・評価分布・両TOP5・レビュー変更後の統合／回帰、資料整備。今回Seederは実装しない |
| 既知警告 | AGENTS.md管理のSanctum Deprecationを継続管理。警告全文を今回取得したとは扱わず、未承認の依存変更・vendor修正をしない |
| 提出前検証 | READMEに従う新規取得環境の構築・アセット再生成の再現検証は未実施。既存環境のビルド成功と区別して完了記録を残す |
| モバイル検証 | PM省略根拠の原文・回答番号・日付等の確認可能な証跡。現在はユーザー報告に基づくSKIP |
| STEP 09 | 本追記の差分・根拠・保全基準案をレビューし、残存課題と正式仕様適合を別々に判断。実行済みPHP検証の再実行を今回完了扱いにしない |

STEP 08開始時のローカル参照とorigin追跡参照は、mainが2bc85a8fd03cf979a466c3b2f63e12d4cbaf290f、#85が855c2dcb8ce21c462a17ea05c39b7388efea3615、#79がcb5c07c842043ce18f47310b211abaadbf21bc81で一致している。#86のupstreamは未設定。fetchしておらず、GitHubの最新状態を直接確認したという意味ではない。

正式仕様適合・Issue Closeの最終判定は保留する。資料レビューとユーザーによる次工程指示を待ち、STEP 09・Commit・Push・PR作成へ自動的に進まない。AGENTS.mdへの新規追記提案はなく、個別経緯は本資料で管理する。

## 28. Issue #86の正式仕様反映・最終品質検証（STEP 10）

- 更新日：2026-12-02。対象：[Issue #86](https://github.com/715OXY/bookshelf-app/issues/86)、[PR #90](https://github.com/715OXY/bookshelf-app/pull/90)。
- 対象版：feature/issue-86-reading-report-top5、HEAD be79f55bf2d75dd00060dad33a230029694ef0dcにSTEP 10-Dの実装・テスト7ファイルの未コミット変更を加えた状態。
- main統合：be79f55の第1親は991ad326b40f2a3758fda0cb65d9dbcd37807c38、第2親は61e9aeffb45b6a8da04bd2664068f675c8ae0648。Merge commit方式で統合済み。
- STEP 10-A〜Cの調査・保全・設計を経て、10-Dは20/20 PASS、10-Eは全6工程完了との共有記録。今回10-Fは本資料だけを更新する。
- 出典区分：PM仕様はSTEP 10-Aで正本を確認した記録、実装は10-Fで直接読んだ現行コード、実行・DB・ブラウザ結果はユーザーが共有した10-F指示の確定記録に基づく。Codex自身の再実行・ブラウザ操作結果ではない。今回、過去の詳細実行ログ・15枚の原画像を再取得・再レビューしたとは扱わない。
- 1〜27節の旧要件版・暫定仕様・PM回答未確認・テスト実績・当時のGit状態は履歴として保持する。現在の適用仕様は本節を参照する。

### 28-1. 正式要件・PM明示回答と現在の適用仕様

正本はプロジェクト資料保存先の「最新版‗奥島 聖吾さん_新模擬案件_Bookshelf_要件シート_20261129.xlsx」のPM回答記入済み会議後版。開発リポジトリとは別の原本であり、編集・複製していない。STEP 10-Aで質問本文・対応案・回答を合わせて確認した記録を再利用する。ヒアリングシートの回答セルは以下のとおり。N93:N102の状態欄「確認中」と、L列のPM明示回答の存在を区別する。

| 根拠・回答セル | 現在の適用仕様・扱い |
|---|---|
| H091／L93 | 認証済み本人の全レビュー。総数・評価分布はレビュー単位、読了冊数はbook_idの重複排除件数、平均は本人全レビュー評価の算術平均 |
| H092／L94 | 同一書籍の本人最高評価を代表値とし、4以上を抽出。書籍IDで重複排除し最大5冊 |
| H093／L95 | 各レビューを各所属ジャンルへ1件ずつ計上し、レビュー件数・算術平均を算出。複数所属はそれぞれに計上。未所属はジャンル統計だけ対象外で、基本統計・分布・高評価書籍から除外しない |
| H094／L96 | 書籍は代表評価降順→書籍登録日時降順→書籍ID降順。ジャンルは丸め前平均降順→レビュー件数降順→ジャンルID昇順。各最大5件、表示順位は連番 |
| H095／L97 | 集計過程で中間丸めせず、表示時に平均を小数1桁へ。レビュー0件は件数・冊数0、平均表示「-」、分布5区分すべて0、両TOP5は空リスト |
| H096／L98 | 期間・履歴集計ではなく現在の保存データを対象とし、レビュー追加・更新・削除後も再取得した本人レビューから再集計 |
| H097／L99 | 承認された生成ルールを満たす範囲で乱数生成の偏りを許容。各値・会員への均等分布や全パターン出現を保証する要件に置き換えない |
| H098／L100 | 質問内容が不明との趣旨。既存DBへのSeeder再適用範囲は未解消。#87で管理し、初回空DBへの投入と再実行を区別 |
| H099／L101 | ジャンル所属・書籍削除等も最新情報で集計する。変更前の情報を保持する履歴統計ではない |
| H100／L102 | 入力を持たない認証付きGET /reportsには専用入力バリデーション不要。既存認証を省略する承認ではない |

H091〜H096の回答は「問題ありません。」。H099は「最新の情報で集計すればＯＫです。」、H100は「バリデーションなしで大丈夫です。」の明示回答に基づく。平均0件の内部値0.0は既存の承認済み内部データ契約として維持し、有効な評価点とは扱わない。

基本要件の出典は同版のシート5「画面設計」D21:I21、シート7「機能要件」C48:I48。専用FormRequest不要はシート8-1 F144:J144とも整合する。複数レビュー許可はシート11 D35およびH008／L10の明示回答に基づく。他機能のランキング回答をレポート仕様へ転用していない。

#86までのService・Feature Testによる再取得・再集計の検証と、#87のHTTP CRUD操作を含む統合検証を区別する。#87の最終統合検証を完了済みとはしない。

### 28-2. H094の変更履歴とNULLに関する技術判断

| 項目 | 内容 |
|---|---|
| 旧暫定仕様 | 代表評価降順→書籍IDの数値昇順（21節T05） |
| 正式仕様 | 代表評価降順→books.created_at降順→書籍IDの数値降順 |
| 変更理由・根拠 | 20261129版ヒアリングH094／L96のPM明示回答を実装へ反映 |
| 影響 | 高評価書籍TOP5の表示順と、同評価書籍の5位・6位の採否。Serviceと既存テスト6ファイル |
| 対象外 | 基本統計・評価分布・ジャンル集計、Controller・Route、提供Blade、Model・Migration・Factory・Seeder |

登録日時はbooks.created_atであり、books.published_dateやreviews.created_atではない。T01〜T15のうち実装修正はT05に限定し、他14項目の既存仕様を維持した。

同評価では登録日時ありをNULLより優先し、双方NULLなら書籍ID降順とする。代表評価は日時の有無より優先する。これはPM明示回答そのものではなく、ユーザー承認済みの技術設計。開発DBのcreated_atがtimestamp・NULL許可・秒単位精度であるとの10-E6-B読み取り結果（28-6節）を踏まえた防御的処理であり、新規Migrationや既存データ補正は行っていない。

### 28-3. 正式仕様反映後の実装・公開データ契約

[ReadingReportService::buildTopRatedBooks](../app/Services/ReadingReportService.php)（PHPDoc 101〜109行、本体110〜139行）だけを本番変更対象とした。STEP 10-Dの本番差分は11行追加・2行削除。

1. toBase・groupByで書籍ID単位へ集約し、本人レビューのmax(rating)を整数代表評価とする。
2. getRelation('book')で取得済みBookを参照し、getRawOriginal('created_at')を内部キー_registered_atへ保持する（123行）。
3. 代表評価4以上を抽出し、次の比較を適用する（127〜129行）。
4. ソート後にtake(5)・values()を実行し、公開4キーへ明示的に変換してall()で返す（130〜138行）。

```php
($right['rating'] <=> $left['rating'])
    ?: strcmp($right['_registered_at'] ?? '', $left['_registered_at'] ?? '')
    ?: ($right['id'] <=> $left['id'])
```

評価とIDは整数で比較する。日時は保存されたY-m-d H:i:s形式のraw値を使用し、NULLは比較時だけ空文字として扱う。Modelの日時属性を書き換えない。DB取得時とUnit FixtureのsetRawAttributes(..., true)でoriginalが同期されるため、Unitへ日時キャストによる接続依存を追加しない。

公開契約は0始まりのlist<array{id:int, title:string, author:string, rating:int}>を維持し、_registered_atを含めない。5件未満は実件数、0件は空リスト。4統計全体の契約は22-3節と同一で、提供Bladeを変更していない。

取得済みCollection・Book・ジャンルだけを参照し、追加SQL・再取得・遅延ロードを追加しない。入力Collection・Modelの属性・original・関連・同一性を変更しない。これらは今回の静的確認に加え、28-4・28-5節の共有済み自動テストで検証された。SQLの具体的な取得絶対件数や新規カバレッジ値は推測しない。

### 28-4. H094テスト設計・実装とHD01〜HD12

以下6クラスを変更し、新規ファイルは追加していない。日時FixtureはT0=2026-11-20 10:00:00、T1=2026-11-23 10:00:00、T2=2026-11-25 10:00:00に固定し、Factory速度・現在時刻・偶然の生成順に依存させない。

| クラス | 現在の件数 | 変更・維持した内容 |
|---|---:|---|
| [ReadingReportTopRatedBooksTest](../tests/Unit/Services/ReadingReportTopRatedBooksTest.php) | 7 | 既存5件を維持・修正し2件追加。最高評価・境界・数値ID・NULL・入力順を検証 |
| [ReadingReportStatsContractTest](../tests/Unit/Services/ReadingReportStatsContractTest.php) | 3 | 固定日時、書籍順30・10・20。公開契約・空状態・入力非変更を維持 |
| [ReadingReportStatsIntegrationTest](../tests/Feature/ReadingReportStatsIntegrationTest.php) | 3 | 固定日時、本人4統計の書籍順C5・A5・B4、更新後同評価A4・B4 |
| [ReadingReportScreenTest](../tests/Feature/ReadingReportScreenTest.php) | 7 | 既存6件の書籍順・先頭リンクを調整し、出版日NULLの1件を追加 |
| [ReadingReportStatsQueryEfficiencyTest](../tests/Feature/ReadingReportStatsQueryEfficiencyTest.php) | 1 | 全冊T0、書籍ID降順の先頭5件。ジャンル順・計測・安全フックを維持 |
| [ReadingReportScreenQueryEfficiencyTest](../tests/Feature/ReadingReportScreenQueryEfficiencyTest.php) | 1 | 同じ固定日時・順位変更をHTMLへ反映。描画込み計測を維持 |
| 合計 | 22 | 新規追加3件。既存テスト削除・アサーション緩和なし |

新規3メソッド：

- TopRatedBooksTest 93行：test_同評価では識別子より登録日時の降順を優先する
- 同102行：test_同評価では登録日時ありを優先し日時が共に未設定なら識別子降順にする
- ScreenTest 215行：test_出版日が未設定でも登録日時順で表示し書籍詳細へ遷移できる

| ID | 条件 | 対応テスト・独立期待値 |
|---|---|---|
| HD01 | 代表評価最優先 | TopRatedBooksTest 26行。評価4/T2のID99より評価5/T0のID10・2を先にする。102行では評価5/NULLも評価4/日時ありより先 |
| HD02 | 登録日時降順 | 同93行。ID1/T2、ID10・2/T0で1・10・2。ID順だけでは不合格 |
| HD03 | 数値ID降順 | 同26行。文字列入力ID10・2、同評価・同日時で10・2 |
| HD04 | 日時あり優先 | 同102行。日時ありID1がNULLのID10・2より先 |
| HD05 | NULL同士ID降順 | 同102行。NULLのID10がID2より先 |
| HD06 | 同評価6冊のTOP5境界 | 同70行。日時境界は1・5・4・3・2でID6を除外。同日時では6・5・4・3・2でID1を除外 |
| HD07 | 入力順序非依存 | 同36行。複数レビューを含む入力と逆順入力で完全一致 |
| HD08 | 公開キー・型・順序 | 同48行とStatsContractTest 16・81行。id・title・author・ratingのみ |
| HD09 | 追加SQL・クエリ効率 | Q01 32行、Q02 38行。1→5→10冊、集計追加SELECT・全SQL 0、取得・描画で件数増加なし |
| HD10 | 出版日NULL互換 | ScreenTest 215行。先に生成したA/T2と後のB/T0でA・B。配列・HTML・星・リンク・詳細GET |
| HD11 | 他統計の維持 | StatsContractTest 16行、StatsIntegrationTest 30行、Q01・Q02。summary・分布・ジャンルの既存期待値を維持 |
| HD12 | 入力データ非変更 | StatsContractTest 42行。属性・original・関連Model・Collectionキー・同一性の前後一致 |

全条件の対応自動テストは10-Eの共有記録で合格済み。#86の9クラスは従来30件から33件へ増加し、変更不要のGenreRatingsTest 6件・AuthenticationTest 3件・NavigationTest 2件は維持した。#84の6件、#85の11件、#86の33件で、読書レポート全体は14クラス・50件。

### 28-5. STEP 10-Eの最終品質検証実績

出典はユーザー共有のSTEP 10-F指示に記載された確定実績。以下の工程確認数とPHPUnitのテスト件数を混同しない。Codexは本資料更新時に再実行していない。

| 工程 | 工程確認 | 共有された実測結果 |
|---|---|---|
| E1：DB安全 | 18/18 PASS | DatabaseConnectionTest：1 passed、6 assertions、0.19秒、終了コード0 |
| E2：正式仕様反映対象 | 24/24 PASS | Unit 10 passed・246 assertions・0.14秒、Feature 12 passed・1,306 assertions・3.52秒。合計22 passed・1,552 assertions |
| E3：既存読書レポート回帰 | 22/22 PASS | Unit 13 passed・149 assertions・0.10秒、Feature 15 passed・706 assertions・3.47秒。合計28 passed・855 assertions |
| E4：最新main統合後の全体回帰 | 25/25 PASS | 検出・実行とも969件、968 passed・1 known deprecated、12,722 assertions、46.68秒、終了コード0 |
| E5：Pint・差分・保全 | 20/20 PASS | Pint v1.30.4、239ファイル全件PASS、終了コード0、自動整形なし。Git Diff Check正常 |
| E6：PC確認・保全 | 全工程完了 | A：18/18、B：最終14/14、C：実施17項目すべてPASS、D：18/18。詳細は28-6・28-7節 |

E2とE3は対象クラスを分け、重複除外後の合計は50 passed・2,407 assertions（1,552+855）。E1のDB安全確認は別計上。E3のGenreRatingsTestは6件、AuthenticationTestは3件、NavigationTestは2件であり、事前期待件数の区分誤りを訂正したもの。テスト欠落・追加による差ではない。

E4は失敗・エラーなし、意図しないSkipなし、新規Deprecationなし。#79の出版日NULL化・ISBN検索・書籍API等の関連回帰を含む。#85 Close時に保留した最新main統合後の実行時回帰は解消した。#87の保存済み変更を統合した後の回帰は未実施。旧921ケースを現在の固定期待件数として使用しない。個別検証と全体回帰を合算せず、実行時間は単発参考値として扱う。

既知DeprecationはLaravel Sanctum v3.3.3、vendor/laravel/sanctum/src/HasApiTokens.php:46、HasApiTokens::createToken()の引数$expiresAtに対する暗黙的Nullable型宣言（PHP 8.5）。検出テストはTests\Unit\Models\BookTest::test_登録者との多対一関連が定義されている。今回の共有ログの警告内容・メソッド・引数・検出テストは既知事象と一致したとの確定記録で、新規事象ではない。依存関係・vendor・警告抑制設定は変更していない。

### 28-6. PC環境・独立SQL・ブラウザ確認と限界

#### 環境と読み取り専用DB調査

10-E6-Aは18/18 PASS。SailのLaravel・MySQL・phpMyAdmin稼働、public/hot不在、manifest.json存在、欠落・空アセット0件。app-BPrTyeqd.jsは55,131 bytes、app-CQXkJoQy.cssは41,213 bytes。GET|HEAD /reports、reports.index、ReadingReportController@index、web・Authenticate:webを確認した共有記録。今回のアセット再ビルドなし。

10-E6-Bは最終14/14 PASS。実効接続先MySQL / laravel、同一接続のREAD ONLYトランザクションと一貫性のあるスナップショットで、独立SQLから期待値を取得。ReadingReportServiceの出力を期待値に流用せず、ROLLBACK成功・終了コード0。データ追加・更新・削除、Migration・Seeder実行は行っていないとの共有結果。Codex自身はDBに接続していない。

| 確認対象 | 開発DB読み取り結果 |
|---|---|
| 2026_11_26_000000_make_books_published_date_nullable | 適用済み、batch 4 |
| books.published_date | date、NULL許可 |
| books.created_at | timestamp、NULL許可、秒単位精度 |

これは対象の読み取り調査結果であり、ブラウザ操作前後のDB全データの同一性を検証したという保証ではない。

#### PCブラウザ結果

10-E6-Cは実施17項目・17 PASS・FAIL 0。会員ID 2・4・7・3を使用。根拠はユーザーの操作報告と、共有スクリーンショット15枚に対するChatGPTの目視レビュー結果。Codex自身がブラウザを操作した、または今回原画像を再確認したとは記録しない。

| 会員ID | 基本統計・分布（星1→5） | 高評価書籍・補足 |
|---|---|---|
| 2（主検証） | レビュー7・読了7・平均4.3、分布0・0・1・3・3 | TOP5 ID 6・5・4・11・10。6位ID9は非表示 |
| 4 | レビュー6・読了6・平均4.5、分布0・0・0・3・3 | TOP5 ID 3・2・1・8・7。6位ID6は非表示。会員切替による集計非混入 |
| 7 | レビュー0・読了0・平均「-」、分布全区分0 | 両TOP5の空状態 |
| 3 | 高評価書籍4冊のみ、5位のダミーなし | 画面補足値：レビュー7・読了7・平均3.9、分布0・0・3・2・2。画面内整合確認であり詳細独立SQL期待値は未取得 |

主検証会員ID2の順位は、1位サピエンス全史（ID6・評価5）、2位坊っちゃん（ID5・評価5）、3位7つの習慣（ID4・評価5）、4位コンテナ物語（ID11・評価4）、5位FACTFULNESS（ID10・評価4）。対象6冊の登録日時は2026-11-06 06:32:26で、同評価・同日時のID降順とTOP5境界を確認した。旧暫定仕様でTOP5に入った火花（ID9）が外れ、コンテナ物語が入ることを独立SQLと画面で照合した。/books/6・/genres/4への遷移も確認した。

| 順位 | ID2のジャンル（件数・表示平均） | ID4のジャンル（件数・表示平均） |
|---|---|---|
| 1 | 自己啓発：1件・5.0 | 小説：1件・5.0 |
| 2 | 歴史：2件・4.5 | ビジネス：1件・5.0 |
| 3 | 科学：2件・4.5 | 技術書：2件・4.5 |
| 4 | ビジネス：3件・4.3 | 自己啓発：2件・4.5 |
| 5 | 小説：3件・4.0 | 歴史：1件・4.0 |

実施対象はBC01〜BC06、BC08、BC10〜BC11、BC13〜BC16の13項目とEX01〜EX04の4項目で、計17項目すべてPASS。未提示のEX個別名称は補完しない。

| ブラウザ未検証条件 | 理由・保証範囲 |
|---|---|
| BC07：複数レビューの最高評価採用 | 主候補データの条件不足。対応自動テストはPASS |
| BC09：同評価の登録日時降順 | 主候補データの条件不足。対応自動テストはPASS |
| BC12：複数レビューの重複排除 | 主候補データの条件不足。対応自動テストはPASS |
| 登録日時NULL・出版日NULLのレポート表示 | 今回のブラウザでは未検証。対応自動テストと区別 |
| モバイル実ブラウザ | 今回の対象外。PMによる検証免除を得たという意味ではなく、自動テスト合格とも区別 |

NetworkパネルのスクリーンショットでCSSのHTTP 200を確認したとのレビュー結果。UI-86-01〜03の再発なし、レイアウト・星・グラフ正常。操作を阻害する新規JavaScriptエラーなしはユーザーのConsole確認報告に基づく。添付画像自体はNetworkパネルであり、Consoleエラー0件の独立証明ではない。画像のリポジトリ追加は行わない。未検証条件をブラウザ合格件数へ含めない。

### 28-7. 最終検証版・成果物保全と今回の資料更新範囲

10-E6-Dは18/18 PASS・終了コード0、64/64 MATCHとの共有記録。内訳は実装7、DB安全4、AGENTS.md・本資料2、既存読書レポート回帰8、提供Blade36、ビルド済みアセット3、#87保存コミット内4。Git参照・作業ツリー差分は不変だった。

その資料更新前の実測差分はHEADに対して7ファイル・+134/-44、mainに対して13ファイル・+1968/-0。これは今回の資料追記分を含まない。実装7ファイルの固定ハッシュは10-D・10-Eの保全基準を維持し、資料更新のために現在値へ基準を取り直さない。

10-Fでは本資料だけを更新し、編集対象を除く63件（作業ツリー上59ファイルと#87保存コミット内4ファイル）を保全する。作業ツリー上59件は実装7、DB安全4、AGENTS.md、既存回帰8、Blade36、アセット3。README.mdは追加確認として別計上する。#87の成果物を現在の#86作業ツリーへ復元しない。

本資料の変更前SHA-256はa104c5b40e411e25796d3fcf7afa06790ebfe8afcada7a6bf0ef374fecb6d314。既存の歴史的本文を保持し、冒頭・関連節へ現在の適用先を案内して28節を追記する。更新後の資料ハッシュ・行数・差分と保全実測値は10-F完了報告で示し、自己参照となる新ハッシュは本資料へ埋め込まない。

今回PHPUnit・Pint・ブラウザ・DB・ビルドを再実行せず、Git参照・インデックス・GitHubを変更しない。資料だけの変更後状態を新たな実行検証版として扱わない。

### 28-8. 解消事項・継続課題・次工程

| 区分 | 現在の状態・引継ぎ |
|---|---|
| #84・#85 | Close済み。#85はPR #89マージ済み。完了コメントは[Issue #85](https://github.com/715OXY/bookshelf-app/issues/85#issuecomment-7305839977)を参照 |
| #85のmain統合回帰保留 | 28-5節E4の最新main統合後実行検証で解消。13〜19節の歴史的な未完了記録は保持 |
| #86正式仕様 | H091〜H096等と照合し、T05のH094差分を実装・検証済み。本資料更新時点で未Close |
| #86 Git工程 | PR #90は既存。10-Gで正式仕様反映コミットをPushしPR更新予定。今回Commit・Push・Ready化・Merge・Issue Closeは行っていない |
| #87保全 | feature/issue-87-reading-report-integration、22dd7c8ccdea7691baecc8a5f5e68e8935f21c83の中間保存。#87完了を意味しない |
| #87再開条件 | #86正式反映・マージ完了後、保存成果物を照合し最新mainと統合。IT02へ固定同一登録日時と正式順Y4→X4を反映 |
| #87未完了工程 | 応用Seeder・HTTP CRUD統合検証、関連・全体回帰、Pint、ブラウザ・最終レビュー、資料・README更新。保存前の個別合格を最終統合完了へ読み替えない |
| H097〜H100 | 28-1節の回答・適用範囲を引き継ぐ。特にH098の既存DB再適用範囲は未解消で、Seederを実行する理由にしない |
| ブラウザ未検証 | 28-6節のBC07・BC09・BC12、登録日時NULL・出版日NULL表示、モバイル対象外を継続記録 |
| 資料の軽微な不整合 | PM回答後も状態欄「確認中」、出版日の旧必須記載等は出典差として管理。H094反映の根拠を否定するものではない |
| 既知Deprecation | 28-5節のSanctum事象を継続管理。未承認の依存更新・vendor修正・警告抑制は行わない |
| 提出前 | 新規取得環境でREADMEに従う構築・ビルドの再現検証、提出版・提出資料の確定は未完了。既存環境の成功と区別 |

正式仕様反映と技術検証の完了を、PRマージ・Issue Close・#87完了・提出準備完了と同一視しない。今回の資料差分・保全結果をレビューした後に10-Gへ進む。AGENTS.mdへの追加提案はなく、本節の個別経緯を規約へ転記しない。

## 29. Issue #87：応用Seeder・統合検証・資料更新（STEP 08）

- 更新日：2026-12-03。対象：[Issue #87](https://github.com/715OXY/bookshelf-app/issues/87)、feature/issue-87-reading-report-integration。
- 対象版：HEAD 9a0d4dda0eaca7d36d9a2bda0fd03eacd59ce1ba（Tree 02f6905e8039958921032fb687f8af813fb46140）にCRUD統合テストのR3変更とH099追加テストを加えた状態。
- #87中間保存は22dd7c8ccdea7691baecc8a5f5e68e8935f21c83。#86完了後のmainは9c34b5f0780c54b616df4b8658387e9cf9b000af。上記HEADの第1親が中間保存、第2親がmainで、main...HEADは0/2。
- 出典区分：正式仕様は今回直接参照した原本、実装は現行ファイルの読み取り、実行実績はユーザー承認済みSTEP 08指示の確定記録に基づく。Codexが今回テスト・DB・ブラウザ検証を再実行した結果ではない。H2の原画像16枚や過去実行ログの再取得・再レビューも行っていない。
- 1〜28節は当時の履歴を保持する。28-8節の#87未完了工程等に対する今回の更新は本節を参照。#87最終コミット・PR・マージ・Closeは未確定であり、実装・検証の完了と区別する。

### 29-1. 正式要件・PM回答・技術判断の根拠

正本はプロジェクト資料保存先の「最新版‗奥島 聖吾さん_新模擬案件_Bookshelf_要件シート_20261129.xlsx」。会議前資料・旧版と区別し、今回読み取りで再確認した。開発リポジトリへ複製せず、原本は変更していない。

| 原本の参照箇所 | 確認内容 |
|---|---|
| シート7 機能要件 C48:I48 | 本人の4統計、ユニーク読了冊数、4星以上・最大5冊、ジャンル平均・件数・最大5件、詳細リンク、未認証/login |
| シート8-1 バリデーションルール詳細 D144:J145 | 専用FormRequest・独自入力メッセージなし、auth:webによる認証必須 |
| シート9 シーディング要件 D6:F12 | 固定11冊と関連、既存Seeder依存順、応用の登録者ランダム化・レビュー生成条件 |
| シート10 テスト要件 C3・D7・E26:F26 | ケース設計は開発側、応用カバレッジ80%以上の目標、読書レポートのFeature Test。今回新しいカバレッジ計測はない |
| シート11 データ要件 D20:I31・D35:D37 | Model関連、複数レビュー許可、関連組合せ重複禁止、自己登録本への投稿等 |
| シート12 テーブル仕様書 E43:J46・E52:J67・K71 | 評価1〜5、レビュー外部キー、関連一意制約、CASCADE・RESTRICTの設計 |

ヒアリングシートは質問J列・対応案K列・PM回答L列を合わせて確認した。N93:N102の「確認中」は状態欄であり、L列の明示回答と区別する。K列だけを承認と扱わない。

| ID・行 | PM回答と反映 |
|---|---|
| H091／93 | 「問題ありません。」本人の全レビューを個別計上し、読了冊数だけ書籍IDを重複排除。Service・統合テストで維持 |
| H092／94 | 「問題ありません。」本人最高評価を代表値とし、4以上を最大5冊。複数投稿・削除後の再選定を検証 |
| H093／95 | 「問題ありません。」各レビューを現在の各所属へ計上、未所属はジャンル統計のみ除外 |
| H094／96 | 「問題ありません。」代表評価降順→書籍登録日時降順→ID降順。ジャンルは未丸め平均降順→件数降順→ID昇順。28-2節の変更履歴を維持し、R3で期待値を追従 |
| H095／97 | 「問題ありません。」途中丸めなし、表示小数1桁、0件平均「-」・5区分0・両TOP5空 |
| H096／98 | 「問題ありません。」本人の現存レビューを再表示時に再取得・再集計。期間・履歴保持を追加しない |
| H097／99 | 「生成ルールを満たしていれば問題ありません。割り当てがランダムなので偏りは許容範囲となります。」均等分布・全会員や全評価の出現を保証しない |
| H098／100 | 「ちょっと質問の意味が分からないです。」既存DB再適用範囲は未解消。承認ではない |
| H099／101 | 「最新の情報で集計すればＯＫです。」現在の所属ジャンル・現存レビューで再集計。IT08・IT09で補完 |
| H100／102 | 「バリデーションなしで大丈夫です。」専用入力検証なし。認証・本人限定取得は維持 |

登録日時NULLを同評価内の後順位、NULL同士をID降順とする扱いは28-2節のユーザー承認済み技術設計であり、PMの明示指定としない。0件平均の内部値0.0も表示「-」に接続する内部契約で、有効評価ではない。

### 29-2. 応用Seederの実装と初回投入

[BookSeeder](../database/seeders/BookSeeder.php)・[ReviewSeeder](../database/seeders/ReviewSeeder.php)とシート9 E6・E11:E12を直接照合した。

- 書籍は基本版と同じ固定11冊。タイトル・著者・ISBN・出版日・説明・画像URL・ジャンルを維持し、新規登録時のuser_idを全会員Collectionのrandom()->idで選ぶ。
- ReviewSeederは会員5人・書籍11冊を事前確認する。各書籍でrand(2, 4)件を選び、users->random($reviewCount)で同一書籍内では異なる投稿者を選ぶ。評価はrand(1, 5)、対応コメント候補からランダム選択してcreateする。
- 初期空DBではレビュー22〜44件。同一書籍内の投稿者重複なしは1回のSeeder生成条件であり、通常機能の複数レビュー許可を制限しない。
- H097に従い、登録者・投稿者・評価の偏りを許容する。各会員・各評価・各書籍登録者が必ず均等に現れるとは保証しない。

| 評価 | 正式要件と実装で一致したコメント候補 |
|---|---|
| 5 | 素晴らしい本でした！／人生が変わりました。／何度も読み返しています。 |
| 4 | とても参考になりました。／読みやすくておすすめです。／期待通りの内容でした。 |
| 3 | 普通でした。／可もなく不可もなく。／期待したほどではなかった。 |
| 2 | 少し期待外れでした。／内容が薄い印象。／もう少し深掘りしてほしかった。 |
| 1 | 残念ながら合いませんでした。／期待と違いました。 |

[DatabaseSeeder](../database/seeders/DatabaseSeeder.php)の呼出順はUser→Genre→Book→Review→Favorite→ReviewLike。FavoriteSeederは各会員3〜5冊、ReviewLikeSeederは各レビュー0〜3人・投稿者本人を除外し、いずれもsyncWithoutDetachingを使う。お気に入り・いいねはレポートの集計母数ではない。

[DatabaseSeederTest](../tests/Feature/DatabaseSeederTest.php)はSeederを読み戻して期待値を作らず、固定11冊・評価別14文言を独立定義する。属性・登録者の有効性・全ジャンル関連、各書籍2〜4件・投稿者重複なし、総数22〜44、評価整数1〜5とコメント対応、お気に入り・いいね・中間行全件の整合を確認する。乱数の具体的な出現回数を固定しない。

### 29-3. H098と既存DBへの再適用

H098の回答は仕様承認ではなく、引き続き確認が必要である。以下は現行コードから確認した挙動と今回の作業範囲を示す。

| 処理 | 初回空DBと再適用の違い |
|---|---|
| BookSeeder::firstOrCreate | ISBNが存在すれば登録者を含む既存属性を保持。既存書籍の登録者を必ずランダム再割当する処理ではない |
| Book::genres()->sync | 既存書籍でも指定ジャンルへ同期し、既存の関連を追加・除去し得る |
| ReviewSeeder::create | 既存レビューを保持して新規生成する。会員5人・書籍11冊の条件を満たす再実行ではレビューが追加され得る |
| Favorite・ReviewLike | syncWithoutDetachingは既存関連を除去しないが、関連を追加し得る |
| DatabaseSeeder全体 | 全体として冪等ではない。途中失敗を含む一括ロールバックを保証するラッパーもない |

初期空DBへの投入条件を、既存DBの再適用承認へ読み替えない。既存開発DBへの応用Seeder再適用は未実施。既存データの強制更新・削除・件数調整、H098解消のためのコード変更は今回行わない。[README](../README.md)へ再実行時の注意を反映する。

### 29-4. レビューHTTP CRUD統合検証・H094追従

[ReadingReportReviewCrudIntegrationTest](../tests/Feature/ReadingReportReviewCrudIntegrationTest.php)の既存7テストを維持した。レビュー操作はHTTP経由、集計確認は各時点のGET /reportsで行い、Serviceの計算結果を期待値へ流用しない。

| ID | 目的・検証した変化 |
|---|---|
| IT01 | 未読Xへの投稿。レビュー1→2・冊数1→2・平均4.0→4.5、両TOP5を更新 |
| IT02 | 既読Xへ追加投稿。レビュー2→3・冊数2を維持、平均3.5→11/3、代表評価と順位を再計算 |
| IT03 | 本人評価3→5→2の編集。高評価境界・分布・平均・ジャンル順位の変化 |
| IT04 | Xの代表評価5のレビュー削除後、残存4を代表値に再計算。関連いいね削除と他レビュー保持 |
| IT05 | 本人最後のレビュー削除後、他会員レビューを残し、本人4統計・HTMLの完全空状態 |
| IT06 | 他会員による正常な投稿・編集・削除後も本人集計へ非混入 |
| IT07 | 書籍登録者でも他会員レビューの編集画面・更新・削除は403。レビュー・いいねと両会員の統計を保持 |

R3ではX・Yのbooks.created_atを同じ2026-11-20 10:00:00に固定し、raw値の一致アサーションを追加した。Xを先に生成してX.id < Y.idを確認する。IT02の追加投稿後は旧期待値X4→Y4を、H094の同評価・同日時のID降順に従うY4→X4へ変更した。平均11/3・分布[0,0,1,2,0]等は維持し、本番Serviceを追加変更していない。Factoryの実行速度や偶然の生成日時に順位を依存させない。

### 29-5. H099追加統合検証と保証範囲

[ReadingReportBookGenreIntegrationTest](../tests/Feature/ReadingReportBookGenreIntegrationTest.php)へIT08・IT09を追加した。追加2件という件数・Fixture・検証項目はPM指定ではなく、ユーザー承認済みの品質検証方針である。

| ID | 検証内容・独立期待値 |
|---|---|
| IT08 | AがB所有のXへ評価5。Bが所属G→Hへ変更、旧G削除、新Hの削除拒否。4時点でAとして再取得し、総数1・冊数1・平均5.0・分布[0,0,0,0,1]・X5を維持し、ジャンルだけG→Hへ追従。書籍属性・レビュー・必要関連の保持を確認 |
| IT09 | BがXを正当に削除。AのX5・X4が除外され、Y4だけ残る。総数3→1・冊数2→1・平均13/3→4.0、分布[0,0,0,2,1]→[0,0,0,1,0]、書籍X5,Y4→Y4、ジャンルG2件4.5,H1件4.0→H1件4.0。HTML平均4.3→4.0も確認 |

IT08の紐付きジャンル削除はHTTP 403ではなく、一覧へのリダイレクトとerrorフラッシュで拒否する現行仕様。IT09はX・レビュー・いいね・お気に入り・book_genresの連鎖削除を確認し、会員・ジャンルを保持する。Yに関するbooks・reviews・book_genres・favorites・review_likesの5テーブルの対象行だけを全属性比較する。DB全レコードの比較ではない。

| 品質検証項目 | 対応 |
|---|---|
| H99-01 レビューCRUD後の再集計 | IT01〜IT07 |
| H99-02 ジャンル所属変更後の再集計 | IT08のG→H |
| H99-03 書籍削除後の再集計 | IT09 |
| H99-04 ジャンル削除・削除制約 | IT08の旧G削除と紐付きH拒否 |
| H99-05 他会員所有書籍の操作後の追従 | IT08・IT09のBによる操作とAの再取得 |

設定した5検証項目への適合確認であり、あらゆる業務操作経路の網羅を意味しない。固定Fixtureは応用Seederから独立させる。本人選定はauth:web・Request::user()、取得はUser::reviews()->with('book.genres')、4統計はCollectionで再計算する既存責務を維持する。書籍登録者・出版日で集計対象を限定せず、集計結果の永続化・履歴保存も追加しない。

### 29-6. 確定品質検証実績（ユーザー実行記録）

以下はSTEP 08指示で共有された確定実績の転記であり、今回の再計測値ではない。

| 工程・対象 | 結果 |
|---|---|
| 07-A DatabaseConnectionTest | 1 passed・6 assertions |
| 07-B DatabaseSeederTest | 1 passed・675 assertions |
| 07-C CRUD統合 | 7 passed・954 assertions |
| 07-D 既存読書レポート14クラス | 50 passed・2407 assertions |
| 07-E2 関連機能回帰24クラス | 216ケース、215 passed・既知deprecated 1・2447 assertions |
| 07-E4 H099追加統合 | 2 passed・396 assertions |
| E4のCRUD再実行 | 7 passed・954 assertions |
| E4全実行（DB安全確認を含む） | 10 passed・1356 assertions・5.15秒 |
| 07-F PHPUnit全体 | 978ケース、977 passed・既知deprecated 1・14401 assertions・45.61秒・終了コード0 |
| 07-G Pint 1.30.4 --test | 241 files・規約違反0・自動整形なし・終了コード0・成果物変更なし |
| 07-I 最終品質レビュー | ChatGPTによる共有ログ等の15項目レビュー、15/15 PASS、STEP 07完了・PHP追加修正不要。独立した新規実行ではない |

全体回帰はFailed・Errors・新規Warnings・新規Deprecation・Skipped・Incompleteがすべて0。既知Deprecation 1件はLaravel Sanctum 3.3.3のHasApiTokens::createToken()、$expiresAtの暗黙的Nullable宣言で、Tests\Unit\Models\BookTest::test_登録者との多対一関連が定義されているに対応する。共有記録では既知事象と一致。依存関係・vendor・警告抑制設定は変更していない。

| 重複を除いた対象区分 | 集計 |
|---|---|
| 段階別累積 | 277ケース＝276 passed＋既知deprecated 1、6885 assertions |
| 読書レポート関連 | 16クラス・59 passed・3757 assertions（2407＋954＋396） |
| #87直接検証 | Seeder 1＋CRUD 7＋H099 2＝10件・2025 assertions（675＋954＋396） |

E4でのDB安全確認・既存CRUD再実行を段階別累積へ二重加算しない。上記区分と全体回帰も重複するため合算しない。Assertionsは各実行の実測値で、Seederのランダム生成により次回も同数になる保証はない。実行時間は単発参考値である。

DB安全機構は[phpunit.xml](../phpunit.xml)、[CreatesApplication](../tests/CreatesApplication.php)、[TestCase](../tests/TestCase.php)、[DatabaseConnectionTest](../tests/Feature/DatabaseConnectionTest.php)を維持。RefreshDatabase使用クラスは再構築前にtesting環境・MySQL・設定DB名testing・SELECT DATABASE()の実DB名testingを確認する。今回これらを静的確認しただけで、実接続確認を再実行していない。SQL効率は既存テストを継承し、未提示のSELECT絶対回数を推測しない。

### 29-7. PCブラウザ統合検証（共有結果と制約）

| 工程 | 共有結果・証拠区分 |
|---|---|
| 07-H1 | 20/20 PASS。Sail、PHP 8.5.12、MySQL 8.4、実効DB laravel、public/hot不在、GET /reports・reports.index・ReadingReportController@index・web／Authenticate:web |
| 07-H2 | 当初13 PASS・1 N/A・0 FAIL・0未確認、画像16枚。STEP 08-BでBV09を訂正後は14/14 PASS・N/A 0・FAIL 0・未確認0 |
| 07-H3 | 18/18 PASS。#87成果物5/5、#86成果物8/8、保護対象9/9、Blade36/36、ビルド済みアセット3/3の保全。追加ブラウザ操作前の実績であり、操作後の保全はSTEP 08-Cで確認 |
| H1〜H3合計 | 当初51 PASS・1 N/A。訂正後は20＋14＋18＝52/52 PASS・N/A 0・FAIL 0。PHPUnit件数と混同しない |

独立期待値は本番Serviceを使わず、開発DBの読み取り専用トランザクション内のSQLから取得したとの共有記録。ロールバック完了確認済みで、業務データへの直接書き込みは未実施。今回CodexはSQLを再実行していない。

| 検証会員ID | 総レビュー／読了／平均表示 | 分布（星1→5） | 高評価書籍ID順 | ジャンルID順 |
|---|---|---|---|---|
| 2 | 7／7／4.3 | 0,0,1,3,3 | 6,5,4,11,10 | 4,6,7,2,1 |
| 4 | 6／6／4.5 | 0,0,0,3,3 | 3,2,1,8,7 | 1,2,3,4,6 |
| 7 | 0／0／- | 全5区分0 | 空状態 | 空状態 |

| 順位 | ID2のジャンル：件数・表示平均 | ID4のジャンル：件数・表示平均 |
|---|---|---|
| 1 | 自己啓発：1・5.0 | 小説：1・5.0 |
| 2 | 歴史：2・4.5 | ビジネス：1・5.0 |
| 3 | 科学：2・4.5 | 技術書：2・4.5 |
| 4 | ビジネス：3・4.3 | 自己啓発：2・4.5 |
| 5 | 小説：3・4.0 | 歴史：1・4.0 |

BV01〜BV14はBV09以外の13項目PASSという共有記録。未認証のログイン誘導、ログイン後閲覧、ナビ、書籍詳細遷移、会員切替、再読み込み後の整合を確認済みと報告されている。BV09の共有判定は「ジャンル別評価欄に直接リンクが存在しないためN/A」。

**BV09の証拠差異（STEP 08時点の履歴）：** 今回直接確認した[提供Blade](../resources/views/reports/index.blade.php)117行にはgenres.showへのa要素が存在し、正式要件シート7 H48のジャンル詳細リンク指定とも一致する。共有されたN/A理由と現行ソースに差異があるため、BV09の対象要素・実画面・記録の再照合が必要である。N/AをPASSへ変更せず、リンク欠落を実装上の事実とも断定しない。提供Bladeへの追加・変更は行っていない。

- H2は既存開発データの検証であり、新しい応用Seeder投入後のブラウザ検証ではない。
- 異なる書籍登録日時の優先順位・複数レビューからの代表評価選定は今回のブラウザでは未検証。対応順位条件とH099の書籍・ジャンル操作後の再集計はPHPUnitで検証済み。
- H2では既存業務データを変更・削除しない方針。開発DB全レコードの前後比較は実施していない。
- 当初H2のCSS HTTP 200は画像、JavaScript HTTP 200はH1とユーザー報告が根拠で、Network画像はCSSフィルタ適用状態だった。STEP 08-Bで「すべて」表示・キャッシュ無効化による直接証跡を補強した（下記）。
- スマートフォン実機は今回の対象外。PMが正式に免除したとする根拠は今回確認していない。
- ログイン用メールアドレス・パスワード・Cookie・セッション情報は本記録へ転載しない。

#### STEP 08-Bによる追加確認・判定訂正（DC17）

2026-12-03にユーザーがPCブラウザで追加確認し、ChatGPTが操作報告とスクリーンショット5枚をレビューしたとの、承認済みSTEP 08-C指示の確定記録に基づく。今回Codexがブラウザを操作したり原画像を直接レビューした結果ではない。

当初07-H2では操作報告からリンクなしと判断しBV09をN/Aとした。STEP 08でシート7 H48・Blade117行のリンクとの相違を発見し再確認対象とした。その後08-Bで実画面のリンク存在・遷移を確認したため、当初N/Aを誤判定として最終PASSへ訂正する。リンク実装の修正による解消ではなく、提供Bladeは不変。当初リンクを認識できなかった具体的な原因は未確定で、推測しない。上のN/A・差異記録は訂正前の履歴であり、現在の未解消事項ではない。

| 追加確認ID | 検証内容 | 結果 |
|---|---|---|
| B01 | ジャンル欄のリンク存在 | PASS |
| B02 | 自己啓発ジャンル詳細への遷移 | PASS |
| B03 | ジャンル詳細・所属書籍一覧の正常表示 | PASS |
| B04 | マイレポートへの復帰 | PASS |
| B05 | 復帰後の4統計一致 | PASS |
| B06 | CSS HTTP 200 | PASS |
| B07 | JavaScript HTTP 200 | PASS |

会員ID2で/reports→ジャンル別評価傾向TOP5の1位「自己啓発」→/genres/4→マイレポート→/reportsを確認。リンク確認画像では左下にlocalhost/genres/4、遷移先では「ジャンル：自己啓発」と「仕事は楽しいかね？」「嫌われる勇気」「7つの習慣」「人を動かす」の4冊を表示したとの記録。所属書籍4冊はジャンル詳細の表示件数で、本人のジャンル別レビュー1件とは異なる。

復帰後は総レビュー7・読了7・平均4.3、分布[0,0,1,3,3]、高評価書籍ID順[6,5,4,11,10]、ジャンルID順[4,6,7,2,1]が一致。H1の取得済み独立SQL期待値と比較したもので、今回新規SQLを実行した結果ではない。

Networkの「すべて」表示・キャッシュ無効化・再読み込みによる追加画像で、reports、app-CQXkJoQy.css、app-BPrTyeqd.js、外部フォントのCSS、フォント3件、favicon.icoの計8リクエストが各HTTP 200だったとのレビュー記録。BV13のCSS・JSの追加直接証跡とする。全操作期間の全通信や将来の外部リソース可用性を保証しない。

08-Bは7/7 PASS・FAIL 0・未確認0、追加画像5枚。画像累計は16＋5＝21枚。訂正後の07-H2は14/14 PASS、07-H全体は52/52 PASS。補足7項目は既存BV項目と重複するため52へ加算せず、PHPUnit件数・Assertionsにも加算しない。その他のブラウザ未検証条件は解消扱いにしない。

### 29-8. 資料更新の範囲・保全・引継ぎ

STEP 08で編集するのは本資料と[README](../README.md)だけ。本資料は冒頭へ本節の案内を1行追加し、第29節を追記する。第1〜28節の本文・過去の暫定仕様・検証数値を保持する。READMEは現行レポート機能、応用Seeder、既存DB再実行時の注意、最新品質実績と本資料への参照を更新する。

READMEの取得→環境設定→依存導入→Sail起動→Migration・初期投入→アセット→アクセスの手順を、追跡済みcompose.yaml・composer.json／lock・package.json／lock・vite.config.jsと静的照合した。PHP 8.5用Sail・MySQL 8.4・既存Vite構成を変更せず、破壊的な初期化手順を追加しない。新規取得環境での一連の構築・ビルド再現は未実施で、提出前の確認事項として残る。

品質確定済み#87成果物5ファイル、#86 PHP成果物7ファイル、DB安全4ファイル、AGENTS.md、提供Blade36ファイル、アセット3ファイル、既存テスト・Migration・Factory・依存関係等を保全対象とする。許可資料2件の更新後SHA-256・行数・差分、全保全結果はSTEP 08完了報告で示し、資料自身の新ハッシュを自己参照で埋め込まない。これは承認された資料更新による基準変更であり、無断の保護対象除外ではない。

STEP 08-CでDC17（BV09）・DC19（READMEのAPI出版日説明）を解消した。APIの更新省略時保持は現行実装とIssue #79のユーザー承認済み採用仕様を記述し、H090のPM最終確認とは区別する。継続事項はH098、H090（API更新時の出版日省略に関するPM最終確認）、新規取得環境のREADME再現確認、既知Deprecation、応用カバレッジ80%以上の達成状況未確認、今回のブラウザ未検証条件。資料レビューとユーザーの次工程指示を待つ。今回PHP・テスト・Blade・設定・AGENTS.mdを変更せず、PHPUnit・Pint・artisan・DB・Docker・ビルド・ブラウザ・Git／GitHub変更操作は行わない。STEP 09へ自動的に進まない。
