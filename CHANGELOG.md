# changelog

all notable changes to this project are documented in this file, in the format of
[Keep a Changelog 1.1.0](https://keepachangelog.com/en/1.1.0/). the project follows semantic
versioning, and a breaking change is a change to the public API that README.md defines under
"versioning": every class, interface, enum and trait of the library without the `@internal` tag,
and the filter the library applies.

## [unreleased]

## [1.4.0] - 2026-12-26

### added

- `Codec\Lifecycle` names the phases of the lifecycle of a resource,
  `Create`, `Read`, `Update`, `Delete` and `Query`,
  and `Codec\VisibilityFilter` the phases a value is decoded or described for:
  a value of a request takes the phases of its method, a JSON:API document those of its operation,
  and a value of a response `Read`.
- the argument `visibility` of `ObjectCodec` names the phases each member is visible in,
  and that of `OneOfCodec` the phases of each variant, every phase by default.
  a request that sends a part its phase does not admit gets 422 in a body
  and 400 in a query parameter or a filter,
  a response carries the parts visible in `Read`,
  and the contract describes each phase with the parts it admits:
  a part visible in `Read` alone is marked `readOnly`, and one not visible in `Read` `writeOnly`.
- the violations `member_not_allowed`, `ViolationCode::MemberNotAllowed`,
  and `variant_not_allowed`, `ViolationCode::VariantNotAllowed`,
  refuse a member and a variant of a `oneOf` that the phase of the request does not admit,
  at the member and at the member that names the variant.
  a member visible in `Read` alone keeps `read_only_member`.
- every built-in codec takes a `VisibilityFilter` as the last parameter of `decode()`
  and the one parameter of `schema()`, and passes it to the codecs of its parts.

### deprecated

- a codec whose `decode()` or `schema()` does not declare the visibility filter:
  `build()` of `ApiBuilder` reports each such class, and the library calls it without the filter.
  2.0 declares the filter in the signatures of `Codec`.
- a call of `decode()` or `schema()` of a built-in codec without a filter,
  which decodes for every phase of a request and describes every phase.
- the arguments `readOnly` and `writeOnly` of `ObjectCodec`,
  which `visibility` replaces.
- `forRequest()` and `forResponse()` of `Codec\Schema\Schema`:
  the `schema()` of a codec takes the filter of the phases the value is for.
- a member that the schema of a codec marks `readOnly` or `writeOnly`
  is left out of the contract of a request or of a response, which 2.0 keeps whole.
- the codes `read_only_member` and `read_only_field` of a refusal,
  which 2.0 names `member_not_allowed` and `field_not_allowed`.

each of these but the codes raises a silenced `E_USER_DEPRECATED`
under the prefix `Since polunich/wp-jsonapi 1.4.0:`, as the Symfony deprecation contracts do:
an error handler receives it, and PHP's own handler neither shows nor logs it,
so PHP never writes it into the body of a response.
`UPGRADE-2.0.md` says what replaces each of them.

### fixed

- an attribute whose `OneOfCodec` has variants that a response carries and no request writes
  declares them with `visibility`: the contract of a create and of an update leaves them out,
  and the library refuses them with 422 `variant_not_allowed` at the member that names the variant;
  a value of no variant gets `value_not_allowed` with the variants the request may send.
  the contract listed every variant in every request, and the handler refused the others itself.

## [1.3.0] - 2026-12-22

### added

- `queryParameterHandling()` of `ApiBuilder` sets whether a query parameter a route does not declare
  passes, stands on the links or gets 400, for a parameter of WordPress and of another plugin alike.
- the filter `polunich_wp_jsonapi_query_parameter_handling` changes the same handlings of an API
  for the site and the other plugins.
  under either no link carries a nonce, the key of a security scheme or `_method`,
  and `rest_route` always passes.

### changed

- no link carries the key of a security scheme with `in` `query`, nor `customize_preview_nonce`,
  a nonce of WordPress: a URL is shared, logged and stored where a credential must not be.
  the self link and the pagination links of a route that declares such a parameter carried it.
  a client of such a route adds its key to each link it follows, as it sends a header field;
  without the key the route responds with 400 where it requires the parameter,
  and reads the request as one without a key where it does not.

### fixed

- a request may carry the key of a declared security scheme with `type` `apiKey` and `in` `query`,
  which a route that does not declare the parameter refused with 400 `unsupported_query_parameter`.
- a response wrapped by `_jsonp` is sent as `application/javascript`:
  it carried the media type of JSON:API, under which a browser runs no script.
- a request may carry the query parameters WordPress adds to it by itself,
  which every route refused with 400 `unsupported_query_parameter`:
  `_locale`, which `wp.apiFetch` adds to every request,
  `wp_theme_preview` of a site editor preview, the `customize_*` parameters of a customizer preview,
  and `doing_wp_cron`, which the redirect of `ALTERNATE_WP_CRON` adds.
  the top-level self link and the pagination links of the primary data carry
  `_locale`, `wp_theme_preview`, `customize_changeset_uuid`, `customize_autosaved` and `customize_theme`,
  since WordPress generates the response from them.
- an ajax request of a customizer preview with unsaved changes is read as its caller wrote it:
  the script of WordPress sends it as a POST and appends the changes to its body,
  so a GET got 415, and the body of a write was no JSON:API document.
- a security scheme with `in` `query` whose `name` is missing, empty or taken fails the API build:
  by a family of JSON:API, `rest_route`, a language parameter
  or a parameter WordPress reads for another purpose, such as `_method`.
  the contract listed a key no request could send.
- a language parameter named `customize_preview_nonce`, a nonce of WordPress, is refused,
  since the links carry the language parameter.
- `_fields` in the body of a request has no effect on the response:
  WordPress reduced the document to the fields it named, though the query parameter gets 400.

## [1.2.0] - 2026-12-13

### added

- `notFilterable()` of `Declaration\Relationship` closes the filter through a relationship:
  a request that names it gets 400 `unsupported_filter_field`,
  and the contract leaves it out of the filter object of the type.
- `notSortable()` of `Declaration\ToOne` closes the sort through a to-one relationship:
  a sort path through it gets 400 `unsupported_sort`, the `sort` enum leaves it out,
  and a default sort through it fails the API build.
  without either call a relationship opens its filter and its sort as before.

### fixed

- a relationship through which no filter condition lies within the include depth is no member
  of the filter object: its related type declares operators for neither its id nor an attribute,
  and reaches no such condition through its own relationships in the relationships left.
  the contract listed the member though every request that named it got 400;
  such a request still gets 400, now with the relationship as its `source.parameter`.
  the filter object of a type lists the members of the largest depth some request filters
  the type with, and the object of a type no request filters those of its include depth;
  every type keeps its filter object and its condition schemas under the keys of 1.1.0.
- the first example of `README.md` declares `notSortable()` on the owner of a pet,
  since its store cannot order by the owner; `sort=owner.id` reached the store
  and built an `ORDER BY` without a column.
- after these fixes a plugin writes its committed contract again with `openapi build`,
  which `openapi check` otherwise reports as differing.

## [1.1.0] - 2026-12-03

### added

- `errorResponse()` of `ApiBuilder`, `Declaration\Endpoint`, `Declaration\AtomicRoute`,
  `Declaration\ResourceType` and `Declaration\Relationship` declares a status
  the plugin's code gives, such as the one an exception mapper returns
  or a `JsonApiException` a handler, a store or a permission throws, with what it means there.
  the contract lists it on the operations the declaration names,
  and the one the API declares on every operation;
  a status a type or a relationship declares for a write
  stands on every atomic route that takes the type as well, led by the operation it belongs to.
  where the library derives the status too, the declared description follows its own,
  and a declared 405 names `Allow`.
  no response changes: a status declared nowhere is still sent,
  and the contract assertions refuse it.

### fixed

- every route of a type and every endpoint evaluates `If-Match` and `If-None-Match`,
  so each of their operations reads both fields and lists 412, and a reading lists 304;
  where the representation carries no entity tag, the fields state that it matches `*` alone.
  the contract listed 412 on the conditional writes alone
  and 304 on the readings of a versioned resource alone,
  so the contract assertions refused such a response.
- every route of a type lists 415 for content that is not JSON:API, whatever the method,
  where it listed it on the routes that read a document alone;
  the 415 of a route and of an endpoint names an `ext` the route does not apply.
- the atomic route lists among its parameters the `If-Match` it refuses with 412,
  and lists that 412.
  it lists 428 only where a type it takes enables a write that requires `If-Match`,
  where it listed it for any type that requires preconditions, even one whose writes it cannot run.
  its 428 says that such a write is sent as a single request to its own route, with `If-Match`,
  where it said the request carried no `If-Match`, which on the atomic route gets 412.
- a relationship write lists the 204 it responds with
  where the resource it wrote can no longer be read.
- every response without content names `Vary`, which the server writes on each.
- the 304 of a representation with an entity tag states that `If-None-Match: *` gives it as well,
  and that a listed tag matches by the weak comparison.
- the description of `ETag` names the responses that carry none:
  to a request with include, and to one that negotiates a media type other than JSON:API.
- after these fixes a plugin writes its committed contract again with `openapi build`,
  which `openapi check` otherwise reports as differing.
- `build()` refuses two bodies of an endpoint that one `Content-Type` picks together,
  such as `text/csv; charset=utf-8` and `text/csv; header=present`,
  which both read `text/csv; charset=utf-8; header=present`.
  it refused such a pair only where the media type of one carries that of the other,
  and the content of a request that named both was read by the body declared first,
  which neither the declaration nor the contract stated.

## [1.0.0] - 2026-09-26

### added

- the routes of JSON:API 1.1 for every declared type: the collection, the resource, and the related
  and relationship routes of each relationship.
- content negotiation with the JSON:API media type, the Atomic Operations extension and the Cursor
  Pagination profile.
- filters with nested `@and`, `@or` and `@not` and 21 comparison operators,
  on attributes and on ids; sorts through a to-one relationship;
  pagination by page number, by offset and by cursor; `include` and sparse fieldsets.
- creates, updates and deletions with write rules per field, the three updates of a to-many
  relationship, client ids, `ETag` and `If-Match`, and `202 Accepted`.
- atomic operations on the routes the API declares, each at a path of its own and for the types it
  names.
- the routes of a type at a path it declares with `path()`, such as `/shop/orders`; every link is the
  path of the route it leads to, filled with the values of its parameters.
- custom endpoints beside the routes of the types, responding in JSON:API or in another media type,
  among them a page of a collection: the library reads its `filter`, `sort` and `page` into the query
  the handler reads, and pages the result as on the collection route.
- query parameters a type or a relationship declares for its routes, decoded by a codec and handed to
  the store beside the families of JSON:API.
- every error as a JSON:API error document, a 401 only with a challenge that applies to the request,
  and WordPress's own errors on a path of a library route converted to one.
- security schemes in the contract, by default the two ways WordPress core authenticates, and per
  operation in place of the API's; a 401 is challenged for the schemes of the operation it refuses.
- the contract command line, `vendor/bin/wp-jsonapi openapi build` and `check`, and PHPUnit
  assertions that validate a response against the committed contract.

[unreleased]: https://github.com/polunich/wp-jsonapi/compare/v1.4.0...HEAD
[1.4.0]: https://github.com/polunich/wp-jsonapi/compare/v1.3.0...v1.4.0
[1.3.0]: https://github.com/polunich/wp-jsonapi/compare/v1.2.0...v1.3.0
[1.2.0]: https://github.com/polunich/wp-jsonapi/compare/v1.1.0...v1.2.0
[1.1.0]: https://github.com/polunich/wp-jsonapi/compare/v1.0.0...v1.1.0
[1.0.0]: https://github.com/polunich/wp-jsonapi/releases/tag/v1.0.0
