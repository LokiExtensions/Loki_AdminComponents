# Require explicit ACL resources for admin component writes

- Date: 2026-12-16
- Status: Accepted

## Context
An admin component's general ACL resource controls access to the component. Reusing that resource for writes when no write permission is configured makes it difficult to grant viewing access without also granting modification access.

## Decision
`Loki\AdminComponents\Acl\ActionAuthorization` resolves only the configured action-specific resource for built-in write actions. Save, duplicate and inline edit require `save_acl_resource`; delete requires `delete_acl_resource`. A missing resource denies the action. Read checks are unchanged.

## Consequences
- Backward compatibility: Components that relied on `acl_resource` alone can still be viewed, but their built-in write actions are denied until the corresponding ACL arguments are configured.
- Behavior: Write buttons and server-side authorization continue to use the same action permission.

## Upgrade notes
Set the relevant block arguments and grant their ACL resources to roles that should be able to modify or delete records. Use distinct viewing and writing resources where roles need different access.
