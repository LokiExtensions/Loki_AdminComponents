# Enforce the UI form data provider's ACL

- Date: 2026-12-28
- Status: Accepted

## Context
An admin form block and its Magento UI component data provider can declare distinct read permissions. The block permission alone does not establish access to a provider with its own ACL resource.

## Decision
`FormDefinitionReader::getAuthorizedDataProvider()` checks the provider's declared `aclResource` before either form definition loading or `FormDefinitionProvider::getData()` reads provider data. The existing block authorization remains in place.

## Consequences
- Roles need both applicable permissions to read a form with a protected data provider. If the provider declares no resource, the block permission still controls access.
- The provider check also covers the submit URL fallback. Denied forms return no provider values or extra data.
