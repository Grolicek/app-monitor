# People from a directory

The monitor signs people in through LDAP, for example Active Directory, OpenLDAP or FreeIPA. An administrator sets it up on the page Directory under System and tests it there before saving.

## Settings for common directories

| Setting | Active Directory | OpenLDAP | FreeIPA |
|---|---|---|---|
| Attribute of the user name | `sAMAccountName` | `uid` | `uid` |
| Attribute of the name | `displayName` | `cn` | `cn` |
| Attribute of the email address | `mail` | `mail` | `mail` |
| Attribute of the identifier | `objectGUID` | `entryUUID` | `ipaUniqueID` |
| Filter for people | `(&(objectCategory=person)(objectClass=user))` | `(objectClass=inetOrgPerson)` | `(objectClass=person)` |

Give the server its own account in the directory that may only read. The identifier must never change and never be given to a second person.

## Connection

- Use LDAPS on port 636 or StartTLS on port 389. Without encryption the monitor talks only to a directory on the same host, because passwords travel over this connection.
- The certificate must name the server as it is entered. Paste the certificate of the own authority when the system does not know it.
- A server that does not answer is given up after 4 seconds, and the next one of the list is tried. After a failure the directory is left alone for 10 seconds.
- While the directory is silent, its people cannot sign in and see a sentence that says so. People with a password of this server are not affected.

## Who belongs to which account

- Only the identifier of the directory connects a person with an account. An equal email address never does. Otherwise somebody who may edit an address in the directory could take over an account, for example the one of an administrator.
- When the address of a person already belongs to a different account, the sign in and the addition by an owner are refused. This also holds for an open invitation. An owner in charge of that account, or an administrator, switches it to the directory on the page of the person.
- An address that belongs to an account with a password of this server or of single sign on always means that account.
- Name and address come from the directory at every sign in and every update. An address that a different account uses is not taken over.

## New people

An unknown person receives an account at the first sign in when this is turned on. The first listed group that holds the person decides about the role, and nested groups count. Without a matching group the default role counts, and without a default role the person is refused.

The groups count only at that moment. Owners change the role afterwards, and a person who leaves a group keeps the access until an owner takes it or the directory disables the person. A removed person is not added again.

## Hourly update

`php artisan monitor:directory-sync` runs every hour when this is turned on. It updates names and addresses. It blocks people who are gone, disabled, expired or outside the filter, and signs them out everywhere, also when they use single sign on. They return with the next update or sign in after the directory shows them again.

When the directory fails or knows none of the present people, nothing changes and the log says why. Without the hourly update nobody of the directory can stay signed in with a remembered device.

The block also reaches an administrator. Keep one administrator with a password of this server, so that a failing directory never locks everybody out. The command `monitor:administrator` in [Operations](operations.md#a-way-back-in) is the last way back.

## Second factor

The second factor of the monitor works for people of the directory too. Turning it on asks for the password of the directory. Whoever signs in through single sign on has the second factor at the provider.
