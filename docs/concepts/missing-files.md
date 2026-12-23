# Missing files

`src/Missing/` and `MissingFilesController`: references to files that don't exist. Read only, and nothing is stored: the page reads all content on every visit, in requests of a few seconds that say where the next one starts (`next`).

- `next` is a place in `Items::parts()`: the part, the record in it and how many items were read. A part of thousands of records starts there in the query (`Items::records()`). Don't go back to counting through all items: on a large site getting there took longer than a request reads for, so the scan hardly moved on.
- The usage index can't answer this, because it only knows references to files that exist. **`AssetsFields`** follows the blueprint (`Item::$blueprint`) instead, since the bare path in an assets field can't be told from other text once the file is gone. **`MissingFiles`** reads the other formats from the string.
- It is strict where the usage scan is generous: a wrong "missing" sends someone looking for nothing. A URL on another domain, a path without an extension or one that a template completes is left out, a link is read up to a `?` or `#` like Statamic does, and every path is checked on the disk before it is reported.
