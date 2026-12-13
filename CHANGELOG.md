# changelog

all notable changes to this project are documented in this file, in the format of
[Keep a Changelog 1.1.0](https://keepachangelog.com/en/1.1.0/). the project follows semantic
versioning, and a breaking change is a change to the public API that README.md defines under
"versioning": every class, interface, enum and trait of the library without the `@internal` tag.

## [unreleased]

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

[unreleased]: https://github.com/polunich/wp-jsonapi/compare/v1.2.0...HEAD
[1.2.0]: https://github.com/polunich/wp-jsonapi/compare/v1.1.0...v1.2.0
[1.1.0]: https://github.com/polunich/wp-jsonapi/compare/v1.0.0...v1.1.0
[1.0.0]: https://github.com/polunich/wp-jsonapi/releases/tag/v1.0.0
