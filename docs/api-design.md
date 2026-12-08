# 公開API詳細設計

> 最新更新：2026-12-07。前半は現行実装の仕様、Issue #43以降の記録は当時の履歴。
> 出版日はWeb/API登録・更新で必須、DBのNULL許可と既存NULLの読取は維持する。
> 単一エラーはerror、項目別422はmessage＋errors。最新の実行検証と承認範囲は[MS17最終化記録](ms17-finalization.md)を参照。


## 対象・根拠

現行仕様は20261205版正式要件の指摘とOXY承認済みSTEP 5-B-2-R・統合最終化指示、および現在のコードを根拠とする。Excel原本を今回再照合した結果ではない。
以下の列挙は基本段階の根拠として保持する。

- MS9：公開API
- Issue #43〜#46
- 基準コミット：848cec6
- Bookshelf要件シート20261114版
- 関連シート：2・3・7・8・10・11・12・13
- PM回答：H007・H058
- 既存の書籍管理機能・FormRequest・Model・Migration

## 設計の状態

前半は2026-12-07時点の実装とOXY承認済み採用方針を反映する。
単一error・項目別422のmessage維持・5XX統一範囲はOXYの設計判断であり、PMによる追加明示承認とは区別する。
以下の初期開発日程と後半の検証記録は当時の履歴である。

2026年11月18日にIssue #43のFormRequest実装と
入力検証・既存機能の回帰確認が完了した。

2026年11月19日時点でIssue #44の正式APIルート、
一覧・詳細取得Controller・Resourceの実装と検証が完了している。
2026年11月19日にIssue #45の登録・更新・削除処理、
共通JSON例外応答および実装範囲の検証が完了した。
正式API全体の最終検証・提出資料との照合はIssue #46で行う。

## 基本方針

- GET一覧・詳細は認証不要。POST・PUT・DELETEはSanctum Bearer認証を要求する。
- POSTの登録者は認証会員から設定し、PUT・DELETEは登録者本人だけに許可する。
- Web用の認証・認可・リダイレクトを変更しない。
- API専用のFormRequest・Controller・Resourceを使用する。
- 既存のModel・DB構造・リレーションを利用する。
- APIの例外応答はJSONに統一する。
- 認証なしの書込APIは後半に残す基本段階の履歴であり、現行仕様には適用しない。

## エンドポイント

| ID | Method | URI | 成功時 |
| --- | --- | --- | --- |
| AP01 | GET | /api/v1/books | 200 |
| AP02 | GET | /api/v1/books/{book} | 200 |
| AP03 | POST | /api/v1/books | 201 |
| AP04 | PUT | /api/v1/books/{book} | 200 |
| AP05 | DELETE | /api/v1/books/{book} | 204 |

AP01・AP02は認証不要、AP03〜AP05はSanctum Bearer認証が必要。AP04・AP05はBookPolicyによる所有者認可を行う。
AP06は共通のSanctumトークン認証仕様であり、独立した発行APIではない。
既存GET /api/userは認証補助ルートで、公開書籍APIの共通Rendererの対象外。
AP07は後述のGET /books/isbn/{isbn}（Webセッション認証付きJSON応答）とする。
PATCHは今回の対象外とする。

## 一覧取得の入力仕様

| 項目 | 入力条件 | 既定値 |
| --- | --- | --- |
| keyword | 任意・文字列・255文字以下 | なし |
| genre_id | 任意・整数・存在するジャンルID | なし |
| page | 任意・整数・1〜2147483647 | 1 |
| per_page | 任意・整数・1〜100 | 20 |

- キーワードはタイトル・著者・ISBNの部分一致。
- キーワードの各検索対象はOR条件でグループ化する。
- ジャンル条件とはANDで組み合わせる。
- LIKE特殊文字（%、_、!）は通常の文字として検索する。
- ESCAPE句とパラメータバインディングを使用する。
- 並び順はcreated_at降順、同日時はid降順。
- ページネーションリンクに検索条件を引き継ぐ。
- 最終ページを超える要求は空の一覧を返す。
- 不正な入力値は422を返す。
- ページ番号の上限は2147483647とする。
- 検索条件に一致する総件数を事前に取得する。
- 有効なページ範囲内の場合のみforPageで書籍を取得する。
- 範囲超過時は書籍取得SQLを発行せず空配列を返す。
- LengthAwarePaginatorとAPI Resourceを使用する。
- 範囲超過時も要求されたページ番号をcurrent_pageに保持する。
- ページリンクはLaravel標準の生成方式を維持する。
- ページリンクには検証済みの検索条件とページ件数を引き継ぐ。
- 巨大OFFSET対策はIssue #44で実装・検証済み。

## 登録・更新の入力仕様

| 項目 | 登録 | 更新 | 入力条件 |
| --- | --- | --- | --- |
| user_id | 指定不可 | 指定不可 | 登録者は認証会員から決定。NULL・空文字・空配列も拒否 |
| title | 必須 | 必須 | 文字列・255文字以下 |
| author | 必須 | 必須 | 文字列・255文字以下 |
| isbn | 必須 | 必須 | 文字列・半角数字13桁・一意 |
| published_date | 必須 | 必須 | 文字列・有効なYYYY-MM-DD形式。省略・NULL・空文字を拒否 |
| description | 任意 | 任意 | nullable・文字列・10000文字以下 |
| image_url | 任意 | 任意 | nullable・URL形式・2048文字以下 |
| genres | 必須 | 必須 | 配列・1件以上 |
| genres.* | 必須 | 必須 | 整数・重複不可・存在確認 |

- 更新時のISBN一意性判定から対象書籍自身を除外する。
- 登録・更新ともuser_idの指定自体を拒否する。
- user_idにはmissingルールを使用し、NULL・空文字・空配列の指定も拒否する。
- PUTも出版日の入力必須。DBのNULL許可と既存NULL書籍の一覧・詳細JSON応答は維持する。
- description・image_urlを省略した場合は従来どおりNULLとして保存する。
- ジャンルの紐付けは指定された内容に同期する。
- 日本語のバリデーションメッセージを定義する。
- 検証済みデータのみを保存処理に使用する。

## JSONレスポンス仕様

### 一覧

Laravel標準のページネーション付きResourceを使用する。

- data：書籍の配列
- links：ページネーションリンク
- meta：現在ページ・総件数等のページ情報

書籍の基本項目：

- id
- title
- author
- isbn
- published_date
- description
- image_url
- genres（id・name）
- average_rating
- reviews_count

レビューが存在しない場合は
average_ratingをnull、reviews_countを0とする。
平均評価は数値として小数第2位まで丸める。

### 詳細・登録成功・更新成功

dataに書籍情報を格納する。
一覧の基本項目に加え、reviewsを含める。

レビューの項目：

- id
- user_name
- rating
- comment
- created_at

レビューが存在しない場合は空配列とする。
出版日はYYYY-MM-DD形式とする。
投稿日時はISO 8601形式とする。
不要なユーザー情報や内部情報は公開しない。

### 削除成功

HTTP 204とし、レスポンスボディを返さない。

## エラー応答

| Status | 用途 |
| --- | --- |
| 400 | 不正なリクエスト形式 |
| 401 | 未認証・無効／期限切れ／失効済みBearer |
| 403 | 所有者認可等の拒否 |
| 404 | 対象書籍不存在・未定義API |
| 405 | 許可されていないHTTPメソッド |
| 413 / 415 | リクエストサイズ超過／非対応メディア形式 |
| 422 | 入力検証エラー・分類対象のDB制約違反 |
| 429 | レート制限超過 |
| 5XX | 対象例外処理で生成する障害応答。元のHTTPステータスを維持 |

- 単一エラーはerrorだけを返し、messageを併記しない。
- 入力検証および分類対象のDB制約違反による422では、errorsに項目別のメッセージ配列を格納する。
- 422の共通messageは「入力内容に誤りがあります。」とする。
- Acceptヘッダー省略時もJSONで返す。
- 内部SQL・接続情報・スタックトレースを公開しない。
- 既存Webのエラー応答を変更しない。
- HTTP標準のエラー用ヘッダーを維持する。
- 書籍不存在404では「書籍が見つかりませんでした。」を返す。
- 一覧取得の422および詳細取得の404はIssue #44で検証済み。
- 405・429・500を含む共通JSON例外応答はIssue #45で実装・検証済み。
- 共通例外処理の対象はapi/v1およびその配下とする。
- その他のAPIおよびWebの例外処理は既存方針を維持する。
- 405ではAllow、429ではRetry-After等の必要なヘッダーを維持する。
- デバッグ設定の有無によらず予期しない内部例外の詳細を公開しない。
- 認証401→対象解決404→所有者認可403→入力検証422の順序を維持する。
- DELETEにも共通異常応答を適用し、成功204・本文なしは維持する。
- 5XX統一は/api/v1と配下のApiExceptionRenderer、およびbooks.isbn専用Handlerが生成する応答に限定する。
- /api/userの親Handler処理、通常Web、Web向けJSONバリデーション、Webサーバー直接応答、例外を経由しないメンテナンス応答、ブラウザーのfetch・JSON解析失敗は対象外。

### 共通エラーメッセージ

| Status | error |
| --- | --- |
| 400 | リクエストの形式が正しくありません。 |
| 401 | Unauthenticated. |
| 403 | この操作を実行する権限がありません。 |
| 404（書籍不存在） | 書籍が見つかりませんでした。 |
| 404（未定義API） | 指定されたAPIは存在しません。 |
| 405 | 許可されていないHTTPメソッドです。 |
| 413 | リクエストのサイズが上限を超えました。 |
| 415 | サポートされていないメディア形式です。 |
| 422（項目情報なし） | 入力内容に誤りがあります。 |
| 429 | リクエスト回数が上限を超えました。 |
| 対象5XX | API通信エラーが発生しました。 |

項目別422は次の形を維持する。API用FormRequest、ApiValidationException、ValidationException、分類対象DB制約違反に共通する。

```json
{"message":"入力内容に誤りがあります。","errors":{"title":["タイトルは必須です。"]}}
```

### AP06：トークンの利用

既存UserのHasApiTokensで発行し、Authorization: Bearerヘッダーに設定する。発行・失効の操作例は[README](../README.md#トークンの利用)を参照。
WebセッションをBearerの代用にしない。実トークンの共有・Git保存は行わない。トークン発行API・管理画面は追加していない。

### AP07：ISBN検索（Web認証）

- GET /books/isbn/{isbn}、ルート名books.isbn。公開APIの/api/v1とは別のWeb認証付きJSON応答。
- Webセッション認証とBookPolicyのcreate権限が必要。入力はパスのASCII数字13桁で、同名クエリによる上書きはしない。
- Google Booksから最大10候補を取得し、最初のISBN_13完全一致候補を採用。検索はDBへ書き込まない。
- 200はtitle・author・description・image_url・published_dateの5文字列。著者は読点で連結し、欠損・不完全出版日は空文字とする。上限超過は422で自動入力を中止する。
- 404は`{"error":"書籍が見つかりませんでした。"}`。
- 500（予期しない障害）、502（接続失敗・外部HTTP異常・不正形式）、503（キー未設定・外部429）、504（タイムアウト）は`{"error":"API通信エラーが発生しました。"}`。ステータス分類・内部原因・ログ方針は維持する。
- 401は「ログインし直してからISBN検索を利用してください。」、403は「ISBN検索を利用する権限がありません。」、ISBN入力不正422は「ISBNは半角数字13桁で入力してください。」。いずれもerrorキー。
- 保存上限超過422は「取得情報が入力上限を超えるため自動入力しませんでした。現在の入力内容は変更していません。手入力してください。」。
- GOOGLE_BOOKS_API_KEYは利用者が設定する。未設定でもアプリ全体は起動し、ISBN検索だけが外部送信なしの503となる。
- 提供Bladeのdata.error参照と固定文言を維持する。H127の欠損出版日・不正検索条件の扱いは判断保留を継続し、PM回答済みにしない。

## データ整合性・取得効率

- 書籍と関連データの変更はトランザクションで処理する。
- 削除時は既存の外部キーによる連動削除方針を維持する。
- レビュー・いいね・お気に入り・ジャンル紐付けを処理する。
- 無関係な書籍・ユーザー・ジャンルは保持する。
- Eager Loadingと関連集計によってN+1を回避する。
- 既存の60リクエスト/分のレート制限を維持する。
- 登録・更新時は書籍本体とジャンル同期を同一トランザクションで処理する。
- 更新時は登録者・レビュー・お気に入り・レビューいいねを保持する。
- 削除時は既存の外部キー制約による連鎖削除を利用する。
- トランザクション内の処理失敗時は部分変更をロールバックする。
- コミット後のResource取得・応答生成障害はロールバック保証範囲外とする。

## FormRequestの実装構成

配置先：app/Http/Requests/Api/V1/

| クラス | 責務 |
| --- | --- |
| ApiFormRequest | 422 JSONエラー応答。認証はルート、所有者認可は更新Request・Policy等で処理 |
| IndexBookRequest | 一覧取得の入力検証 |
| StoreBookRequest | 書籍登録の入力検証 |
| UpdateBookRequest | 書籍更新の入力検証 |

- ApiFormRequestは抽象基底クラスとする。
- IndexBookRequestとStoreBookRequestはApiFormRequestを継承する。
- UpdateBookRequestはStoreBookRequestを継承する。
- 登録・更新ともuser_idを拒否し、更新時はISBN一意性判定から対象自身を除外する。
- ISBNの自身除外にはルートモデルバインディングを利用する。
- 既存Web用FormRequestは変更しない。
- ApiFormRequestはApiValidationExceptionを使用して422 JSON応答を生成する。

## Controller・Resourceの実装構成

| ファイル | 責務 |
| --- | --- |
| routes/api.php | v1公開APIの5ルート定義 |
| app/Http/Controllers/Api/V1/BookController.php | 書籍CRUD・Resourceによる応答生成 |
| app/Http/Resources/Api/V1/BookResource.php | 書籍の共通公開項目 |
| app/Http/Resources/Api/V1/BookDetailResource.php | 共通公開項目とレビュー情報 |
| app/Http/Resources/Api/V1/GenreResource.php | ジャンルの公開項目 |
| app/Http/Resources/Api/V1/ReviewResource.php | レビューと投稿者の公開項目 |

- 一覧取得にはIndexBookRequestを使用する。
- 詳細取得にはルートモデルバインディングを使用する。
- BookDetailResourceはBookResourceを継承する。
- 一覧ではwith・withAvg・withCountを使用する。
- 詳細ではload・loadAvg・loadCountを使用する。
- Resourceでは読み込み済みの関連情報と集計値を使用する。
- 既存のModel・Migration・Web用Controllerは変更しない。
- POST・PUT・DELETEの暫定501応答はIssue #45で正式処理へ置換した。
- 登録・更新・削除の永続化処理はBookWriteServiceへ委譲する。
- 登録・更新の成功応答にはBookDetailResourceを再利用する。
- 対象書籍不存在などの例外はHandlerとApiExceptionRendererで処理する。
- 既存のauth:sanctum付きapi/userルートは維持する。

## Service・例外処理の実装構成

| ファイル | 責務 |
| --- | --- |
| app/Services/Api/V1/BookWriteService.php | 書籍の永続化・ジャンル同期・トランザクション |
| app/Exceptions/Handler.php | APIとWebの例外処理の分離 |
| app/Exceptions/ApiExceptionRenderer.php | API共通JSON例外応答 |
| app/Exceptions/ApiValidationException.php | 入力検証用の422 JSON応答 |
| app/Exceptions/BookConstraintViolation.php | 特定のDB制約違反の分類 |

### DB制約違反への対応

入力検証とDB書き込みの間にデータが変化する可能性を考慮し、
以下の既存DB制約に対応するQueryExceptionを422へ変換する。

| DB制約 | errorsの対象項目 |
| --- | --- |
| books_isbn_unique | isbn |
| books_user_id_foreign | user_id |
| book_genres_genre_id_foreign | genres |

- MySQLのSQLSTATE・エラー番号・制約名を用いて分類する。
- 分類対象外のQueryExceptionは共通500応答とする。
- DB例外の原文・SQL・内部接続情報は公開しない。
- 既存MigrationおよびDB制約は変更しない。

### 例外応答の安全性

- 正規の入力検証にはApiValidationExceptionを使用する。
- ApiExceptionRendererで任意のHttpResponseExceptionを直接返却しない。
- BookWriteService内のHttpResponseExceptionはRuntimeExceptionへ変換する。
- 元の例外はpreviousとして保持し、クライアントへ公開しない。
- Laravelのvendor配下は変更しない。
- Service外で発生する全HttpResponseExceptionを包括的に防ぐ仕組みではない。

## 実装分担

- #43：API詳細設計・FormRequest
- #44：ルート・一覧詳細Controller・Resource
- #45：登録更新削除・JSON例外応答
- #46：統合検証・Web回帰確認・資料更新

## 検証方針

- 未認証での利用
- 入力条件・境界値・日本語メッセージ
- ISBN重複および自身除外
- 登録者の認証会員からの自動設定・登録更新時のuser_id指定拒否
- 検索・絞り込み・ページネーション
- JSON構造・HTTPステータス
- Acceptヘッダー省略時の応答
- 関連削除・失敗時のDB不変
- N+1・既存Web機能の回帰

MS8の検証記録にある284件・2937アサーション成功を
回帰確認の参考基準とする。
MS9のテスト結果はIssueごとに記録する。

## 過去の実装・検証履歴

以下は各時点の記録として保持する。過去の未認証書込み・message単一エラー・出版日任意入力等を現行契約に適用しない。最新結果は[MS17最終化記録](ms17-finalization.md)を参照。

## Issue #43の検証記録

検証日：2026年11月18日

テスト配置先：tests/Feature/Api/V1/

| ファイル | テスト件数 |
| --- | ---: |
| BookValidationTestCase.php | 共通基底クラス |
| IndexBookValidationTest.php | 14 |
| StoreBookValidationTest.php | 20 |
| UpdateBookValidationTest.php | 6 |
| 合計 | 40 |

正式APIの実装に先立ち、Feature Test内に検証専用ルートを
定義してFormRequestの動作を独立して確認した。

検証専用ルートは検証済みデータを返すだけとし、
書籍の登録・更新・削除処理は実行しない。

| 検証項目 | 結果 |
| --- | --- |
| API入力検証テスト | 40件・161 assertions成功 |
| 全体回帰テスト | 324件・3098 assertions成功 |
| PHP構文チェック | 8ファイル成功 |
| Pint | 8ファイル成功 |
| PHPファイル行数 | 全8ファイル200行以内 |
| 既存追跡済みファイルの変更 | なし |

テストコードは責務別に分割し、
分割前後でテスト40件・161 assertionsの成功を維持した。

## Issue #43からの引継ぎ事項

- #44：正式ルート・Controller・Resourceへの接続。
- #44：検索・絞り込み・既定値・ページネーションの実装と検証。
- #44：関連データ取得・集計・N+1対策の検証。
- #45：CRUD・トランザクション・関連削除の実装と検証。
- #45：PUTの任意項目省略時のNULL更新。
- #45：正式APIのJSON例外応答とHTTPステータスの検証。
- #46：正式APIの統合検証・Web回帰確認・資料更新。
- PMへの設計内容の事後確認と要件シートへの反映。

今回の入力検証テストの成功を、
正式API全体の動作検証完了とは扱わない。

## Issue #44の実装・検証記録

検証日：2026年11月19日

作業ブランチ：feature/issue-44-api-read

作業開始時の基準コミット：99a58f9

### 実装範囲

- AP01：書籍一覧取得API。
- AP02：書籍詳細取得API。
- AP03〜AP05：ルート定義と暫定501応答。
- API専用Controllerおよび4種類のResource。
- 正式APIを対象としたFeature Test。

### 自動テスト

テスト配置先：tests/Feature/Api/V1/

| ファイル | テスト件数 | assertions |
| --- | ---: | ---: |
| BookReadTestCase.php | 共通基底クラス | - |
| BookIndexTest.php | 7 | 71 |
| BookIndexSearchTest.php | 9 | 71 |
| BookIndexPaginationTest.php | 10 | 100 |
| BookShowTest.php | 8 | 75 |
| BookQueryEfficiencyTest.php | 3 | 35 |
| 合計 | 37 | 352 |

- RefreshDatabaseによる再現可能なテストを実装した。
- DB初期化前にtesting環境・ドライバー・接続先DBを確認する。
- 既存Factoryを再利用し、必要に応じてジャンル紐付けを同期する。
- Issue #43の入力検証専用テストは変更していない。

### 検証結果

| 検証項目 | 結果 |
| --- | --- |
| 一覧取得APIの簡易HTTP検証 | 15件成功 |
| 詳細取得APIの簡易HTTP検証 | 5件成功 |
| 一覧・既存APIテスト一括実行 | 66件・403 assertions成功 |
| 新規自動テスト | 37件・352 assertions成功 |
| 全体回帰テスト | 361件・3450 assertions成功 |
| 全体回帰テスト実行時間 | 16.16秒 |
| PHP構文チェック | 16ファイル成功 |
| Pint | 20ファイル成功 |
| PHPファイル行数 | 確認対象16ファイルが200行以内 |
| 既存Web機能への回帰影響 | テスト範囲内で検出されず |

### SQL取得効率の実測値

| 検証条件 | SELECT文発行回数 |
| --- | ---: |
| 一覧取得：書籍1件 | 3 |
| 一覧取得：書籍10件 | 3 |
| 詳細取得：レビュー1件 | 6 |
| 詳細取得：レビュー10件 | 6 |
| 最大ページ番号・100件指定 | 1 |

- 書籍数・レビュー数の増加によるSQL発行回数の増加はない。
- 最大ページ番号2147483647の要求では総件数取得のみを実行した。
- OFFSET句およびLIMIT句を含むSELECT文は発行されなかった。
- Resource単体のJSON変換時の追加SQL発行回数は0回だった。
- 上記は指定した検証条件における実測値であり、
  大規模データに対する負荷試験結果ではない。

## Issue #44の不具合修正記録

### レビュー0件の場合にaverage_ratingが欠落する

- 発見工程：STEP 7-2-2。
- 現象：レビューが存在しない場合にaverage_ratingの項目が欠落した。
- 期待値：average_ratingはnull、reviews_countは0。
- 原因：Laravel 10のwhenAggregated内部でissetを使用しており、
  NULL集計値に対して既定のMissingValueが返された。
- 修正：BookResourceのwhenAggregatedの第5引数にnullを指定した。
- 影響範囲：BookResourceおよび継承先のBookDetailResource。
- 再検証：修正前5件成功・2件失敗、修正後7件・71 assertions成功。
- 詳細取得でもレビュー0件時のnull・0・空配列を検証済み。
- Laravel内部ファイルおよびテスト期待値は変更していない。

## Issue #44からの引継ぎ事項

- #45：書籍登録・更新・削除処理の実装。
- #45：トランザクション・ジャンル同期・関連削除の検証。
- #45：登録・更新成功時のBookDetailResourceの再利用。
- #45：PUTの任意項目省略時のNULL更新。
- #45：405・429・500を含む共通JSON例外応答。
- #45：ルート側の404応答と共通例外処理の整合性確認。
- #45：HTTP標準のAllow・Retry-After等のヘッダー維持。
- #46：正式API全体の統合検証・Web回帰確認・資料更新。
- MS10：PHPとLaravel Sanctumの互換性警告の再確認。
- PMへの設計内容の事後確認と要件シートへの反映。

PATCH要求に対する405応答では、Acceptヘッダー省略時に
HTML形式のデバッグ用エラー画面が返されることを確認した。
共通JSON例外応答の実装時に解消する。

Resource単体検証時にSanctumのcreateTokenメソッドについて
暗黙的nullable型宣言のDEPRECATED警告が発生した。
今回のJSON変換への影響は確認されていない。
vendor配下の直接修正は行わず、互換性確認を後続へ引き継ぐ。

Issue #44の検証成功を、書込APIを含む公開API全体の
実装・検証完了とは扱わない。

## Issue #45の実装・検証記録

検証日：2026年11月19日

作業ブランチ：feature/issue-45-api-write

作業開始時の基準コミット：0c56aa5

### 実装範囲

- AP03：書籍登録API。
- AP04：書籍更新API。
- AP05：書籍削除API。
- トランザクション・ジャンル同期・関連削除。
- API共通JSON例外応答とDB制約違反の分類。
- 入力検証専用例外と書き込み処理の安全性補強。
- API書き込み・例外処理・統合検証用のFeature Test。

### 自動テスト

テスト配置先：tests/Feature/Api/V1/

| ファイル | テスト件数 | assertions |
| --- | ---: | ---: |
| BookWriteTestCase.php | 共通基底クラス | - |
| BookStoreTest.php | 5 | 57 |
| BookUpdateTest.php | 5 | 63 |
| BookDestroyTest.php | 3 | 33 |
| BookWriteConflictTest.php | 5 | 40 |
| ApiExceptionTest.php | 8 | 81 |
| ApiRateLimitTest.php | 3 | 458 |
| BookWriteTransactionTest.php | 3 | 42 |
| ApiExceptionSafetyTest.php | 4 | 51 |
| BookApiIntegrationTest.php | 1 | 50 |
| 合計 | 37 | 875 |

- RefreshDatabaseを使用する。
- DB初期化前にtesting環境・MySQL・テスト専用DBを確認する。
- 実際のDB制約違反およびSQL実行直後の障害をテスト内で再現する。
- 関連7テーブルの状態を比較し、部分変更が残らないことを確認する。
- レート制限超過・接続元の分離・制限時間経過後の復帰を確認する。
- 未認証での書籍登録から削除までのライフサイクルを確認する。

### 検証結果

| 検証項目 | 結果 |
| --- | --- |
| 新規自動テスト | 37件・875 assertions成功 |
| 公開API一括テスト（統合テスト追加前） | 113件・1338 assertions成功 |
| ライフサイクル統合テスト | 1件・50 assertions成功 |
| 全体回帰テスト | 398件・4325 assertions成功 |
| 全体回帰テスト実行時間 | 19.50秒 |
| 参照系・異常系HTTP疎通確認 | 5件成功 |
| 書き込み系HTTP疎通確認 | 8件成功 |
| HTTP疎通確認合計 | 13件成功 |
| PHP構文チェック | 18ファイル成功 |
| Pint | 18ファイル成功 |
| PHPファイル行数 | 全18ファイル200行以内 |
| 最大PHPファイル行数 | 175行 |
| Git差分チェック | 全18ファイル合格 |
| 既存Web機能への回帰影響 | テスト範囲内で検出されず |

公開API関連テストは統合テストを含めて114件となった。

### SQL取得効率の回帰確認

| 検証条件 | SELECT文発行回数 |
| --- | ---: |
| 一覧取得：書籍1件 | 3 |
| 一覧取得：書籍10件 | 3 |
| 詳細取得：レビュー1件 | 6 |
| 詳細取得：レビュー10件 | 6 |
| 最大ページ番号指定 | 1 |

Issue #44の検証結果からクエリ数の増加は確認されなかった。
実データを用いた負荷試験ではない。

### HTTP疎通確認

検証環境：Sail・PHP 8.5.12・MySQL 8.4。

接続先：http://localhost/api/v1/books

| 検証内容 | HTTP Status |
| --- | ---: |
| 書籍一覧取得 | 200 |
| 不存在書籍の詳細取得 | 404 |
| 未定義API | 404 |
| 未許可メソッド | 405 |
| 不正な一覧取得条件 | 422 |
| 検証専用書籍の登録 | 201 |
| 登録後の詳細取得 | 200 |
| 不正な書籍更新 | 422 |
| 正常な書籍更新 | 200 |
| 更新後の詳細取得 | 200 |
| 更新後の一覧取得 | 200 |
| 検証専用書籍の削除 | 204 |
| 削除後の詳細取得 | 404 |

- 認証情報およびAcceptヘッダーを明示せずに検証した。
- 405応答でAllowヘッダーが維持されることを確認した。
- レート制限関連ヘッダーを確認した。
- 204応答の本文が空であることを確認した。
- 開発用DBの既存データを保護し、検証専用書籍のみを操作した。

### 開発用DBの整合性確認

| テーブル | 検証前 | 検証後 |
| --- | ---: | ---: |
| users | 5 | 5 |
| books | 11 | 11 |
| genres | 10 | 10 |
| reviews | 32 | 32 |
| book_genres | 16 | 16 |
| favorites | 19 | 19 |
| review_likes | 48 | 48 |
| 合計 | 141 | 141 |

- 全7テーブルについてレコード件数とSHA-256ハッシュ値が一致した。
- 検証専用書籍は削除済み。
- AUTO_INCREMENTの進行は許容する。
- 個人情報等のレコード内容は検証結果に出力していない。

## Issue #45の不具合修正記録

### HttpResponseExceptionが共通JSON例外処理を迂回する

- 発見工程：STEP 7-3-3。
- 現象：意図的に発生させたHttpResponseExceptionのHTML・JSON・
  リダイレクト応答が直接返された。
- 期待値：安全な500 JSON応答に変換される。
- 原因：LaravelのRoute::run()がHttpResponseExceptionを直接捕捉し、
  Handlerを経由せずgetResponse()を返す。
- 修正：BookWriteServiceでHttpResponseExceptionを捕捉し、
  RuntimeExceptionへ変換して再送出する。
- 影響範囲：BookWriteServiceの共通トランザクション処理。
- 再検証：修正前1件成功・3件失敗、
  修正後4件・51 assertions成功。
- トランザクション・DB制約違反の回帰テスト8件・82 assertions成功。
- vendor配下およびテストの期待値は変更していない。
- Service外の全例外経路を包括的に保護するものではない。

## Issue #45からの引継ぎ事項

- #46：基本API全体の最終統合検証・既存Web機能の回帰確認。
- #46：README・要件シート・API詳細仕様・テストケースとの照合。
- #46：HTTPエラー応答および実装仕様の最終確認。
- 実際の並行リクエストによる競合試験は未実施。
- DB制約違反テストはテスト内で競合相当の状態を再現したものである。
- 大規模データおよび並行リクエストによる負荷試験は未実施。
- コミット後の応答生成障害はロールバック保証範囲外。
- MS10：Sanctum認証・所有者認可の追加と互換性確認。
- PMへの設計内容の事後確認と要件シートへの反映。

Issue #45の実装・検証成功は、MS9の全工程完了や
PMによる明示承認を意味するものではない。

## Issue #46の実装・検証記録

検証日：2026年11月19日

作業ブランチ：feature/issue-46-api-verification

作業開始時の基準コミット：
b3c934a7d5c3765f8f2726d55daeb4b16355c338

### 実装・検証範囲

- AP01〜AP05の基本APIの最終統合検証。
- 正常境界値・不正入力・登録者ID指定拒否の追加検証。
- PUT・DELETEの例外応答の安全性とロールバックの追加検証。
- 参照系APIのDB不変性確認。
- 既存Web機能の全体回帰確認。
- 開発環境での最終HTTP疎通確認。
- README・API詳細設計・MS9統合検証記録の更新。

既存アプリケーションコードは変更せず、
不足していた検証をFeature Testの追加によって補完した。

### 追加自動テスト

テスト配置先：tests/Feature/Api/V1/

| ファイル | テスト件数 | assertions | 行数 |
| --- | ---: | ---: | ---: |
| BookWriteBoundaryTest.php | 2 | 51 | 127 |
| BookWriteInvalidInputTest.php | 28 | 384 | 162 |
| BookWriteExceptionSafetyTest.php | 6 | 90 | 145 |
| BookReadIntegrityTest.php | 9 | 99 | 83 |
| 合計 | 45 | 624 | 517 |

- 正常境界値：タイトル・著者255文字、説明10000文字、
  画像URL2048文字、ISBN13桁、ジャンル1件。
- 異常境界値・不正入力は正式なPOST・PUTルートで検証した。
- PUTでのuser_id指定は整数・NULL・空文字・空配列を拒否する。
- PUT・DELETEではSQL実行直後に不適切な例外を発生させ、
  安全な500 JSON応答と関連7テーブルの復元を確認した。
- GETの正常系・異常系9ケースで関連7テーブルの不変性を確認した。
- テスト専用DBの接続確認と既存の共通基底クラスを再利用した。

### 検証結果

| 検証項目 | 結果 |
| --- | --- |
| 既存APIテスト | 114件・1388 assertions成功 |
| 追加APIテスト | 45件・624 assertions成功 |
| 公開API全体 | 159件・2012 assertions成功 |
| 公開API全体の実行時間 | 9.17秒 |
| 全体回帰テスト | 443件・4949 assertions成功 |
| 全体回帰テスト実行時間 | 20.70秒 |
| 参照系・異常系HTTP疎通確認 | 11件成功 |
| 書き込み系HTTP疎通確認 | 8件成功 |
| 最終HTTP疎通確認合計 | 19件成功 |
| PHP構文チェック | 新規4ファイル成功 |
| APIテストのPint | 全24ファイル成功 |
| 新規PHPファイル行数 | 全4ファイル200行以内 |
| 既存アプリケーションコード | 変更なし |
| 既存Web機能への回帰影響 | テスト範囲内で検出されず |

### SQL取得効率の回帰確認

| 検証条件 | SELECT文発行回数 |
| --- | ---: |
| 一覧取得：書籍1件 | 3 |
| 一覧取得：書籍10件 | 3 |
| 詳細取得：レビュー1件 | 6 |
| 詳細取得：レビュー10件 | 6 |
| 最大ページ番号指定 | 1 |

Issue #44・#45からクエリ数の増加は確認されなかった。
最大ページ番号指定時は件数取得SQLのみ発行された。

### 開発用DBの整合性確認

- Sail上のアプリケーションに認証情報・Acceptヘッダーを
  明示せずHTTPリクエストを送信した。
- 検証専用書籍ID13の登録・取得・更新・削除を確認した。
- 不正更新時は422 JSON応答となり、DB内容が一致した。
- 検証後は検証専用書籍および検証用ISBNが残存していない。
- 全7テーブル141レコードの件数・SHA-256が検証前後で一致した。
- AUTO_INCREMENTの進行は比較対象外とした。

## Issue #46のテスト不具合修正記録

### ピリオドを含むJSONエラーキーの取得

- 発見工程：STEP 4-2。
- 現象：ジャンル不存在時のPOST・PUTテスト2件が失敗した。
- 原因：assertJsonPathによる参照時に、genres.0という
  文字列キーが階層区切りとして解釈された。
- 診断：実際のJSON応答には期待するキーとメッセージが存在した。
- 修正：assertJsonValidationErrorsでキーの存在を確認し、
  errorsの連想配列から文字列キーを直接参照する。
- 影響範囲：BookWriteInvalidInputTest.phpのみ。
- 修正前：26件成功・2件失敗。
- 修正後：28件・384 assertions成功。
- API本体・期待する文言・HTTPステータス・DB不変性の条件は変更していない。

## Issue #46の検証範囲と引継ぎ

- 基本APIの未認証利用と応用APIの認証・認可を区別する。
- PUT・DELETEの例外安全性検証を補完したが、
  Service外の全例外経路を保証するものではない。
- トランザクション確定後の応答生成障害はロールバック保証範囲外。
- 実際の並行競合試験・大規模負荷試験は未実施。
- コードカバレッジの数値計測は未実施。
- PM指摘のバリデーション文言およびAPIへの適用範囲は別途整理する。
- PMへの詳細設計の事後確認・Excel原本への反映は未完了。
- 最終検証の対象版と残存事項は
  [MS9統合検証記録](ms9-verification.md)を参照する。
- 最終コミットIDはコミット後のPR本文に記録する。

## PM確認事項

- ページ件数の既定値20件・上限100件
- ページ番号の上限2147483647
- キーワード検索の対象項目・一致条件
- LIKE特殊文字を通常の文字として扱う検索仕様
- 並び順と同一作成日時の場合のID降順
- ページ範囲超過時の空配列・ページ情報・ページリンクの扱い
- 登録者IDの指定方法と更新不可の扱い
- PUTの任意項目省略時のNULL更新
- JSONレスポンスの項目・構造・平均評価の精度
- HTTPステータス・エラー応答形式
- 特定のDB制約違反を422として扱う方針
- Serviceによる永続化処理の分離と例外応答の安全性補強
- トランザクションの保証範囲

## 応用機能への引継ぎ

- POST・PUT・DELETEにSanctum認証を追加する。
- 登録者IDは認証済みユーザーから取得する方式へ変更する。
- 更新・削除にBookPolicyによる所有者認可を追加する。
- 401・403のJSON応答を設計・検証する。
- 現行のApiFormRequest・BookWriteService・ApiExceptionRendererを再評価する。
- 基本APIの未認証書き込みから認証・所有者認可付きの仕様へ移行する。
- SanctumのPHP互換性警告を再確認する。

## Issue #46の残存管理事項

- 2026年11月14日のPM指摘による書籍バリデーション文言3項目は未反映。
- Web側の修正とAPI側への適用範囲の確認を区別する。
- シート10の基本カバレッジ60%超、
  応用機能を含む80%以上の目標に対する数値計測は未実施。
- シート10-1の個別テストケースとの完全な照合は未完了。
- 実際の並行競合試験・負荷試験は未実施。
- 要件シートへの反映対応表と後続工程の管理事項は
  [MS9統合検証記録](ms9-verification.md)を参照する。

## 資料反映先

- シート2：設計タスク・ヒアリング記録
- シート8：APIバリデーション
- シート10：APIテストケース
- シート13：API入出力詳細仕様

Excel原本への反映とPM承認は別途管理する。

## Issue #55による仕様・検証の更新（2026-11-20）

### 入力エラー文言の整合

Web版と共通する書籍入力エラー文言を統一した。

- 必須項目・最大文字数・出版日形式・ジャンル配列形式。
- ISBN重複：「そのISBNは既に使用されています。」
- ジャンル不存在：「選択したジャンルは存在しません。」

詳細な共通文言は書籍管理の最新仕様を参照する。

ISBN重複とジャンル不存在は、
通常の入力検証とDB制約違反時の文言を整合した。

API固有の登録者ID・ページ分割等の文言、
JSONの項目構造、HTTPステータスは維持する。

このAPIへの適用は開発側の設計判断であり、
API固有の個別PM承認が完了したとは扱わない。

### 追加検証

| 対象 | 追加件数 |
|---|---:|
| 必須項目の個別検証 | 11 |
| 不正な入力型・識別子 | 20 |
| 更新直前のジャンル消失 | 1 |
| 合計 | 32 |

- BookWriteRequiredInputTest
- BookWriteInputTypeTest
- BookWriteConflictTestの拡充

公開APIの統合回帰：191件・2396アサーション成功。

一覧・詳細の取得クエリ数は1件と10件の比較で増加なし。
一覧3回、詳細6回を維持する。
最大ページ番号指定時に巨大なOFFSETを発行しない。

保存直前の競合はテスト内で再現したものであり、
実際の並行競合試験・負荷試験とは区別する。

基本版の公開APIは未認証利用を維持する。
Sanctum認証・所有者認可の追加は応用機能で扱う。

### 統合検証記録

- [MS10基本機能Feature Test検証記録](ms10-feature-verification.md)
- [MS10テストマトリクス](ms10-test-matrix.md)

全体検証：617件・7108アサーション。
失敗・未完了0件、既知の非推奨警告1件。
行カバレッジ93.61%。

## Issue #56による最終回帰検証（2026-11-20）

基本版の公開API5操作に変更はない。
既存のAPI関連191テストを含む全体回帰検証を実施した。

公開APIの一覧・詳細の取得クエリ数は従来値を維持。
基本版の未認証利用と共通JSONエラー応答を維持する。

Sanctum認証・所有者認可、401・403応答、
残存する例外分岐の評価は応用機能へ引き継ぐ。

基本版の全体カバレッジは計測済み。
APIへの文言適用範囲は引き続きPM確認事項とする。

詳細：[MS10最終統合検証記録](ms10-final-verification.md)

## Issue #67：Bearer認証の追加（2026-11-24）

- GET /api/v1/booksとGET /api/v1/books/{book}は公開を維持する。
- POST・PUT・DELETEにはauth:sanctumを適用する。
- sanctum.guardを空配列とし、Web認証へのフォールバックを無効化する。
- Bearerのみを受け入れる設定は開発側の実装判断。
- この設定は既存のGET /api/userにも適用される。
- Web画面のセッション認証は維持する。
- 未認証・無効・失効済み・期限切れトークンは401 JSONとする。
- Accept省略時もリダイレクトせず、業務データを変更しない。
- 登録者の自動設定・外部user_id指定拒否（H072）と、
  所有者認可（H073）は後続Issueで実装する。
- 現時点の登録APIは基本版のuser_id入力仕様が残っている。
- 有効トークンのPOST・PUTは入力検証への到達を確認した。
  応用仕様での正常登録・更新を検証済みとは扱わない。

詳細：[MS12認証・トークン運用・検証記録](ms12-token-authentication.md)

## Issue #68：登録者の決定方法と入力仕様（2026-11-24）

- POSTではuser_idを送信せず、Bearer認証した会員を登録者に設定する。
- POST・PUTともuser_idはmissingルールで指定自体を拒否する。
  本人ID・他人ID・NULL・空文字・空配列も拒否対象となる。
- POSTの拒否文言は「登録者IDは指定できません。」とする。
  この文言は開発側の定義であり、PMが個別指定した文字列とは区別する。
- PUTの拒否文言は「登録者IDは変更できません。」を維持する。
- 保存には検証済み項目と、サーバー側で決定した登録者IDを使用する。
- 更新時の所有者保持とISBN一意性検証の自身除外を維持する。
- 出版日は現行Migrationに合わせて必須とし、nullable化は今回行わない。
- description・image_urlの任意入力と、ジャンルの既存検証を維持する。
- GETの公開・入力検証と、既存の日本語422 JSON応答を維持する。
- H072の登録者自動設定・外部user_id指定拒否を反映した。
- 所有者認可と入力検証より認可を優先する接続はIssue #69で行う。
- H077のPUT省略時処理はPM未回答。現行実装を承認済み仕様と扱わない。

詳細：[Issue #68入力仕様・検証記録](ms12-owner-input-verification.md)

## Issue #69：所有者認可とJSON例外応答（2026-11-24）

- API Controllerの登録・更新・削除で$this->authorize()を呼び、
  既存BookPolicyを保存処理前に適用する。
- 登録は認証済み会員、更新・削除は書籍所有者だけに許可する。
- 更新FormRequestのauthorize()でもBookPolicyを使用し、
  Controller本体より先に行われる入力検証より認可を優先する。
- 公開GETの共通FormRequestへ認証必須条件は追加しない。
- PUT・DELETEの応答順序は、未認証401、認証済みの不存在404、
  非所有者403、所有者の入力不備422とする。
- Accept省略時も既存ApiExceptionRendererで日本語JSONを返し、
  リダイレクトしない。403には項目別入力エラーを含めない。
- 拒否時は書籍・レビュー・いいね・お気に入り・ジャンル紐付け等を変更しない。
- 所有者の正常更新・削除と、認可後の処理途中の障害に対する
  500 JSON・トランザクションのロールバックを確認した。
- Policy・例外Renderer・Migration・保存Service自体は変更していない。

詳細：[Issue #69認可・検証記録](ms12-api-authorization-verification.md)

## Issue #70：応用APIの統合検証（2026-11-25）

- 正常入力からuser_idを除去し、認証会員と書籍所有者を明示するテストへ移行した。
- 共通基底での自動認証は行わず、未認証拒否・無効・失効・期限切れ・
  Webセッションのみの拒否ケースを維持した。
- 実Bearerの送信、所有者認可、登録者指定拒否、認可優先、
  不存在、入力不備、関連削除とロールバックを統合検証した。
- 例外・競合試験では障害注入対象への到達を確認した。
  認証や認可による手前の拒否を成功扱いにしていない。
- 保存直前の登録者消失は、認証会員が保存直前に消失する模擬競合として検証した。
- API244件・2958 assertions成功。
- 全体678件・7738 assertions、失敗・エラーなし。非推奨警告1件あり。
- 全体Pint211ファイル成功、APIテスト29ファイルの構文確認成功。
- API一覧は1冊/10冊ともSELECT3回、詳細はレビュー1件/10件とも6回。
  最大ページ番号では件数取得SQLのみを発行した。
- 行94.36%（1070/1134）、メソッド90.14%（128/142）、
  クラス78.57%（44/56）。対象は現在のappディレクトリ。
- SanctumのcreateTokenのexpiresAtに関する非推奨警告は残存。
  vendor修正・警告抑制・依存更新は行っていない。
- H076〜H079等の未回答事項は設計案と区別して継続管理する。
  出版日のnullable化等の未実装応用差分の検証完了とは扱わない。

詳細：[MS12統合検証記録](ms12-integration-verification.md)


## Issue #79：出版日の任意入力・NULL応答（2026-11-26）

- 公式20261121版シート11 G14・シート8 E28とユーザー承認に基づく変更。過去の「出版日は必須・nullable化は別工程」という記録は当時の履歴として保持する。
- POSTは出版日省略・空欄・空白・明示NULLをNULLで保存。PUTは省略なら保持し、送信された空欄・空白・明示NULLはNULLへ変更する。空文字等は既存ミドルウェアで正規化する。
- 有効日付は従来のY-m-dで保存・出力。不正型・不正日付は従来の422 JSONで拒否する。未登録の出版日は一覧・詳細・登録更新応答のpublished_dateにJSON nullを返す。
- 更新省略＝保持は今回のユーザー承認済みの開発側設計。先行調査ではH077の回答欄は空。20261129版H090の回答は「出版日の省略はないです。」。キー欠落時の応答は明示されていないため、OXY承認のもと省略時保持を継続し、後日のPMレビューで確認する。[当局への確認状況](ms13-integration-verification.md#当局への確認状況)を参照。
- description・image_urlの省略時NULL、ISBN必須・13桁・一意性・自身除外、ジャンル、認証会員による登録者決定、所有者認可、競合・例外応答は維持する。

### Web向けISBN検索（公開APIの対象外）

- 認証済み会員向けの `GET /books/isbn/{isbn}`。ISBN-13の最初の完全一致候補を採用する。保存やジャンルの自動選択は行わない。
- 200 JSONの `title`、`author`、`description`、`image_url`、`published_date` はすべて文字列。著者は読点で連結し、欠損項目と不完全・不正な日付は空文字とする。有効日付はYYYY-MM-DD。採用候補の文字数上限超過は422とし、他候補への切替や項目混合は行わない。
- エラーは日本語の `error` を持つJSON。未認証401、認可拒否403、一致候補なし404、ISBN不正・保存上限超過422、外部異常・接続失敗502、外部429・設定不足503、タイムアウト504、内部例外500。
- 提供Bladeは空の日付で既存入力を消去しない。取得後に利用者が対象書籍の出版日を確認し、旧日付が残れば手修正する。

### 出版日の保存・読取テスト

- 必須入力テストの出版日だけを承認仕様へ更新し、新規BookPublishedDateTestでNULL応答・省略保持・明示NULLへの変更等を補う。既存API回帰テストは維持する。
- ユーザー共有では開発DBへのMigration適用後にWebで空欄保存を確認し、公開APIのNULL応答は自動テストで確認した。実HTTP経由の公開API書き込みは今回の共有結果の範囲外。
- 要件対応・DDL隔離テスト・適用復旧条件・段階検証は[MS13統合検証記録](ms13-integration-verification.md)を参照。
