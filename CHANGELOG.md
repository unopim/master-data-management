# v1.0.0

First release of UnoPim Master Data Management as a standalone package, `unopim/master-data-management`. It runs alongside UnoPim PIM or on its own.

## New features

### Modelling

- Configurable entity types with versioned schemas, record code strategies, hierarchies and relation types.
- 14 field types, plus measurement fields with units picked from a measurement family when the Measurement package is loaded.
- Domain templates for customers, suppliers, employees, locations, assets and product references, with their shared code lists and sample records.
- Model export and import as a JSON bundle, validated and run in the background with a notification when done.
- An icon library with bundled Lucide icons and SVG uploads.

### Records

- Golden records with a draft, active, retired, merged and erased lifecycle, optimistic locking and change history.
- File and image fields stored on a private disk and served only to admins who may view the record.
- A records tree that shows ancestors of other entity types as context rows, with status badges.
- Record cards with search and batch loading, and a relationship graph for each record.
- Record lineage and erasure of personal data with a tombstone.

### Matching and stewardship

- Source systems and a crosswalk of cross-references from each golden record to its IDs in every source system.
- A match inbox with suggested records, weighted match rules with exact, fuzzy, token, phonetic, numeric and date comparators, match on write and an optional auto-accept threshold.
- Merge and unmerge, with survivorship rules by source priority, most recent, most complete, keep target or manual choice.

### Reference data

- Versioned, translatable code lists with aliases that map source values onto canonical codes.
- Code list sync to a select or multiselect product attribute, on publish or on demand.
- A master data reference product attribute type that links products to records of one entity type.

### Governance and quality

- Maker-checker approvals for entity types that require them, with field-level diffs and approver notifications.
- Data access grants that scope view, edit, merge and approve rights to an entity type or a hierarchy subtree, per role or per user.
- Completeness scores, quality scans and a quality dashboard with daily trends.

### Integration

- Record, cross-reference and code list imports, scheduled inbox imports with `masterdata:import`, and JSONL or CSV record exports to any filesystem disk.
- REST API under `/api/v1/rest/masterdata` with an OpenAPI document, cursor pagination, ETags, `If-Match` revisions, `Idempotency-Key` replay and upsert by source system ID.
- Webhooks for record events, filtered by entity type and source system.
- Laravel events for record, cross-reference, schema, code list and change request activity.

### Installation and localisation

- `masterdata:install` command with `--standalone` and `--demo` options, and a manufacturing demo dataset.
- Admin screens in all 33 UnoPim locales, with light and dark themes.
