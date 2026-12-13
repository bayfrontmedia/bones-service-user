# [User service](README.md) > Filters

This service subscribes to the following [filters](https://github.com/bayfrontmedia/bones/blob/master/docs/services/filters.md):

- `webapp.response.body`: Adds support of `@candoany`, `@candoall` and `@can` template tags.

The above-mentioned template tags allow content to be included in template files based on user permissions.
The `@candoany` and `@candoall` tags allow for multiple permissions to be listed, separated by a pipe (`|`).

Each opening tag must be on its own line, followed by a line break.
A `Bayfront\BonesService\User\Exceptions\UserServiceException` is thrown if an opening tag is not closed,
or if the template tags are unable to be parsed.

For example:

```html
<p>Content always visible</p>

@candoany:users:read|users:update
<p>Content only visible if user has users:read or users:update permission.</p>
@endcandoany

@candoall:users:read|users:update
<p>Content only visible if user has users:read and users:update permissions.</p>
@endcandoall

@can:users:read
<p>Content only available if user has users:read permissions.</p>
@endcan
```

Template tags can be nested within each other. For example:

```html
<p>Content always visible</p>

@candoall:users:read|users:update
<p>Content only visible if user has users:read and users:update permissions.</p>
@candoall:users:create|users:delete
<p>Content only visible if user has users:read, users:update, users:create and users:delete permissions.</p>
@endcandoall
@endcandoall
```