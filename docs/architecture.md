# AgroStock architecture and network plan

## Context and requirements

AgroStock is a small-cooperative inventory system for seeds, fertilizers,
pesticides and equipment. Staff manage product details, receive and issue
stock, review low-stock and expiry alerts, manage suppliers/categories, and
export a dated movement report. Database-backed Admin and Trainer roles
separate write access from read-only review.

The course-lab target is PHP 8.3 with Apache, MariaDB 11.4, Docker Compose for a
single-host demonstration, Kubernetes manifests for a small cluster, GitHub
Actions for continuous validation, and Linux systemd for host startup.

## Deployment view

```text
Browser / authenticated storekeeper
  | HTTP on 127.0.0.1:8080 (local lab; use TLS proxy for remote access)
  v
AgroStock PHP/Apache container (two replicas in Kubernetes)
  | MySQL protocol / TCP 3306 on private container or cluster network
  v
MariaDB 11.4 + persistent data volume
   | users (password hashes and Admin/Trainer roles)
   | categories, suppliers, inventory_items (product master/current balances)
   + inventory_transactions (receipt/issue, reason, actor, before/after)
```

In Compose, only the web service publishes a host port, bound to loopback;
database port 3306 is not published. In Kubernetes, both Services are
ClusterIP-only; an operator may use `kubectl port-forward` for a lab check.
Production ingress, TLS, backups and secret management must be provisioned by
the platform owner.

The application and image are branded AgroStock. Existing Docker and
Kubernetes resource names retain the `fieldstock` prefix to avoid changing
deployment identity. The forward-only, rerunnable schema migration backfills
SKUs and category records while preserving existing quantities and movement
snapshots. Hard deletion is limited to zero-stock items without ledger history;
items with history can be archived without removing audit records.

## Addressing and ports

| Scope | Name/address | Port | Purpose |
|---|---|---:|---|
| Workspace host | Actual address captured with `ip -brief address` | DHCP | Existing host interface; not reassigned |
| Compose host | `127.0.0.1` | 8080 | Local browser access to the application |
| Compose network | `app` to `db` by service DNS name | 3306 | Private database connection |
| Kubernetes namespace | `fieldstock-web` ClusterIP Service | 80 -> 8080 | Internal HTTP to web Pods |
| Kubernetes namespace | `fieldstock-db` ClusterIP Service | 3306 | Internal MariaDB traffic |

No static address was assigned to the host. Compose/Kubernetes service discovery
provides stable names without coupling the application to a pod IP. Firewall
policy should allow only the approved TLS reverse proxy to reach web workloads
in a production network.

## Selection rationale and boundaries

PHP and MariaDB suit a compact inventory workload and are available as
maintained container images. Compose gives a reproducible local stack;
Kubernetes shows configuration, health checks, scaling and persistence;
GitHub Actions provides repeatable lint/configuration and HTTP integration
checks. Database accounts use password hashes and explicit Admin/Trainer
roles. Admin account creation is a hidden-password CLI operation available only
to a trusted Docker/container operator; there is no public registration form.
Trainer authorization is enforced in PHP on every mutation endpoint, not just
in the UI. The public development trainer account is disabled when
`APP_ENV=production`. This is application-level local account management, not
federated identity/SSO. Compose's database passwords are disposable
development-only defaults; production must use unique managed credentials.
The example database is a single replica, not an HA database, and needs
external backup and recovery controls before production.
