# MongoDB backup and restore (local)

Use this for the local Compose replica set. Back up before destructive operations.

```sh
sh scripts/compose.sh exec -T mongo mongodump --archive=/tmp/slotlock.archive --db=slotlock
sh scripts/compose.sh cp mongo:/tmp/slotlock.archive ./slotlock.archive
```

Restore:

```sh
sh scripts/compose.sh cp ./slotlock.archive mongo:/tmp/slotlock.archive
sh scripts/compose.sh exec -T mongo mongorestore --archive=/tmp/slotlock.archive --drop
```

For Atlas (hosted), use `mongodump`/`mongorestore` against the Atlas URI or Atlas backups. Keep credentials in Infisical; never commit archives.
