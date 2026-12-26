# upgrade to 2.0

2.0 removes what 1.x deprecates. each deprecated use raises a silenced `E_USER_DEPRECATED` with a
message that starts with `Since polunich/wp-jsonapi` and names what replaces it, so a plugin whose
tests run on the last 1.x release without these notices runs on 2.0 unchanged; PHPUnit reports them
where its `<source>` sets `ignoreSuppressionOfDeprecations="true"`. every change below can be made on
1.x already, so the plugin writes its code for 2.0 before it requires 2.0.

## codecs

### the visibility filter of a codec

2.0 declares in `Codec` the phases a value is decoded or described for, as a `Codec\VisibilityFilter`:
the last parameter of `decode()` and the one parameter of `schema()`. a codec of the plugin, a
`SegmentCodec` included, declares it in both, as `?VisibilityFilter $visibilityFilter = null`, which
the signatures of 1.x and of 2.0 accept alike:

```php
// 1.3
public function decode(mixed $input, Pointer $pointer): string
public function schema(): Schema

// 1.4 and 2.0
public function decode(mixed $input, Pointer $pointer, ?VisibilityFilter $visibilityFilter = null): string
public function schema(?VisibilityFilter $visibilityFilter = null): Schema
```

the codec passes the filter to the codecs it holds, and `nested()` of the filter to the codecs of the
members of an object. through 1.x PHPStan reads the signatures of `Codec` without the filter and
reports a filter passed to a `Codec` under the identifier `arguments.count`; the plugin ignores that
identifier where it passes one, until it requires 2.0.

`build()` of `ApiBuilder` reports each codec class without the filter, and 1.x calls such a codec
without it.

### a call of a built-in codec

a plugin that calls `decode()` or `schema()` of a codec itself passes the filter of the phases the
value is for:

```php
// 1.3
$codec->decode($input, Pointer::root());

// 1.4 and 2.0
$codec->decode($input, Pointer::root(), VisibilityFilter::anyOf(Lifecycle::Create));
```

### `readOnly` and `writeOnly` of `ObjectCodec`

2.0 removes both arguments. a read-only member is visible in `Read` alone, and a write-only member in
every phase but `Read`:

```php
// 1.3
new ObjectCodec($properties, $required, readOnly: ['revision'], writeOnly: ['password']);

// 1.4 and 2.0
new ObjectCodec($properties, $required, visibility: [
    'revision' => [Lifecycle::Read],
    'password' => [Lifecycle::Create, Lifecycle::Update, Lifecycle::Delete, Lifecycle::Query],
]);
```

### `forRequest()` and `forResponse()` of `Schema`

2.0 removes both methods. the schema of a value is the one its codec gives for the phases of the
value:

```php
// 1.3
$codec->schema()->forRequest();
$codec->schema()->forResponse();

// 1.4 and 2.0
$codec->schema(VisibilityFilter::anyOf(Lifecycle::Create));
$codec->schema(VisibilityFilter::anyOf(Lifecycle::Read));
```

### a member a codec marks `readOnly` or `writeOnly`

1.x leaves a member that the schema of a codec marks `readOnly` out of each schema the contract
writes for a request alone, and one marked `writeOnly` out of each it writes for a response alone.
2.0 writes the schema of a codec whole: a codec of the plugin leaves out the members the filter does
not admit, or declares them on an `ObjectCodec` with `visibility`.

## error codes

2.0 refuses a part that the API declares and a request of its kind may not send with one family of
codes, `<part>_not_allowed`, which 1.x starts with `member_not_allowed` and `variant_not_allowed`.
the word read-only stays with `readOnly` of the contract, a member only a response carries. two codes
of 1.x change:

- `read_only_member`, of a member visible in `Read` alone, becomes `member_not_allowed`.
- `read_only_field`, of a field the kind of the request does not write, becomes `field_not_allowed`.

a client that tells refusals apart by their code accepts both names through 1.x.
