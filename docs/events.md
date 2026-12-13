# [User service](README.md) > Events

The following [events](https://github.com/bayfrontmedia/bones/blob/master/docs/services/events.md) are added by this
service:

- `user.login`: Executes when a user is logged in using the [login](userservice-class.md#login) method.
  The user ID and expiration timestamp are passed as parameters.
- `user.logout`: Executes when a user is logged out using the [logout](userservice-class.md#logout) method.
  The user ID is passed as a parameter.
- `user.refresh`: Executes when a refresh token is found in the current session or in a refresh cookie
  using the [refresh](userservice-class.md#refresh) method.
  Subscribers to this event are responsible for refreshing the user session (e.g. using the [login](userservice-class.md#login) method).
  The refresh token and a boolean value representing whether the token came from a cookie (refresh)
  are passed as parameters.

## Event subscriptions

This service subscribes to the following events:

- `app.http`: The user session is started with a priority of `1`.