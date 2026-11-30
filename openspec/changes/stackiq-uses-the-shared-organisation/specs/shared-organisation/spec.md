# Shared organisation

## ADDED Requirements

### Requirement: The organisation is OpenRegister's (REQ-SSO-101)

An organisation lookup MUST resolve to OpenRegister's `nc-organisation`
projection when this app has no local organisation schema of its own.

It MUST resolve LOCALLY FIRST where a local schema exists. The projection always
exists once OpenRegister ships it, so preferring it would win on an instance
that has not yet migrated its rows, and those rows would vanish from every
picker with nothing reporting why.

Resolution MUST fail to null when OpenRegister is absent or carries no
projection, so the local schema still answers.

#### Scenario: A fresh install resolves to the projection

- **GIVEN** an instance with no local organisation schema
- **WHEN** an organisation lookup runs
- **THEN** it resolves to `nc-organisation`.

#### Scenario: An un-migrated instance keeps its own rows

- **GIVEN** an instance whose local organisation schema still holds rows
- **WHEN** an organisation lookup runs
- **THEN** it resolves to the local schema, not the projection.

#### Scenario: A missing projection does not blank the lookup

- **GIVEN** an OpenRegister with no `nc-organisation`
- **WHEN** an organisation lookup runs
- **THEN** it falls through to the local schema rather than resolving to nothing.

### Requirement: The catalogue's own facts sit on a profile of the shared organisation (REQ-SSO-102)

The register MUST carry a `catalogOrganization` schema in the stackiq register
that holds every property of the local `organization` schema the
`nc-organisation` projection has no column for, and none of the properties the
projection carries (name, description, summary, OIN, TOOI, RSIN, KvK, PKI,
image, type, registration status).

Its `organization` property MUST `$ref` `nc-organisation`, so the identity facet
is read from the shared organisation and never copied. Organisation-to-organisation
references on the profile (participations) MUST `$ref` `nc-organisation` too.

The profile MUST keep the read grants of the local schema that match on fields
it carries: the organisation-scoped `gebruik-beheerder` and `aanbod-beheerder`
reads and the public `publicationDate <= $now` gate. Adding it MUST NOT change
the local `organization` schema: the readers move in a later step.

#### Scenario: The profile carries what the projection lacks

- **GIVEN** the merged register configuration
- **WHEN** the `catalogOrganization` schema is read
- **THEN** every `organization` property outside the projection's identity facet is on it
- **AND** no identity-facet property is on it.

#### Scenario: The identity is referenced, not copied

- **GIVEN** the `catalogOrganization` schema
- **WHEN** its `organization` property is read
- **THEN** it is required and `$ref`s `nc-organisation`.

#### Scenario: An unpublished profile is not public

- **GIVEN** a profile without a `publicationDate`
- **WHEN** an anonymous reader asks for it
- **THEN** the public publication gate does not admit it.
