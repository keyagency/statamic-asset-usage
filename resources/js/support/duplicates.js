import { formatNumber, mark, parts } from './formatting.js'

const t = 'asset-usage::messages.duplicates'

/** What happens to a file that goes, as parts for MarkedText. A trash of 0 days is none at all. */
export function removalParts(file, keepPath, trashDays) {
    const goes = __(`${t}.${trashDays === 0 ? 'deleted' : 'trashed'}`)
    const uses = file.count
        ? __n(`${t}.moves`, file.count, { count: formatNumber(file.count), path: mark(keepPath) })
        : __(`${t}.unused`)

    return parts(`${goes} ${uses}`)
}

/** What happens to the file that stays, given the files that go. */
export function keepText(removed) {
    const count = removed.reduce((sum, file) => sum + file.count, 0)

    return count ? __n(`${t}.stays_moves`, count, { count: formatNumber(count) }) : __(`${t}.stays`)
}
