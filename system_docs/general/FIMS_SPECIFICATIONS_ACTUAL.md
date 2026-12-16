# NHA FIMS Specifications - 9 VM Architecture (Server Configuration)

**Document Version:** 1.0  
**Last Updated:** 2026-12-10  
**OS:** Ubuntu Server 24.04 LTS  
**Deployment Environment:** On-Premises  

---

## VM Specifications

### VM 1: Load Balancer (fims-lb01)

| Specification | Value |
|---|---|
| **Hostname** | fims-lb01 |
| **Role** | Load balancer |
| **Virtual CPU** | 2 cores |
| **RAM** | 4 GB |
| **Disk 1 (System)** | 32 GB |
| **Disk 2 (Data)** | none |
| **Operating System** | Ubuntu Server 24.04 LTS |
| **Services** | nginx (reverse proxy), HAProxy, SSL/TLS termination |
| **Purpose** | Load balancing, traffic distribution, failover |

---

### VM 2: App Server 1 (fims-app01)

| Specification | Value |
|---|---|
| **Hostname** | fims-app01 |
| **Role** | App server 1 |
| **Virtual CPU** | 8 cores |
| **RAM** | 24 GB |
| **Disk 1 (System)** | 64 GB |
| **Disk 2 (Data)** | none |
| **Operating System** | Ubuntu Server 24.04 LTS |
| **Services** | PHP-FPM 8.4.28, Node.js 24.24.0 LTS, PgBouncer 1.26.1 |
| **Purpose** | API processing, business logic execution |

---

### VM 3: App Server 2 (fims-app02)

| Specification | Value |
|---|---|
| **Hostname** | fims-app02 |
| **Role** | App server 2 |
| **Virtual CPU** | 8 cores |
| **RAM** | 24 GB |
| **Disk 1 (System)** | 64 GB |
| **Disk 2 (Data)** | none |
| **Operating System** | Ubuntu Server 24.04 LTS |
| **Services** | PHP-FPM 8.4.28, Node.js 24.24.0 LTS, PgBouncer 1.26.1 |
| **Purpose** | API processing, business logic execution |

---

### VM 4: Database Primary (fims-db01)

| Specification | Value |
|---|---|
| **Hostname** | fims-db01 |
| **Role** | Database primary |
| **Virtual CPU** | 8 cores |
| **RAM** | 64 GB |
| **Disk 1 (System)** | 32 GB |
| **Disk 2 (Data)** | 150 GB |
| **Operating System** | Ubuntu Server 24.04 LTS |
| **Services** | PostgreSQL 17 (Primary) |
| **Purpose** | Primary database, write operations |
| **Replication** | Streaming replication to fims-db02 |

---

### VM 5: Database Standby (fims-db02)

| Specification | Value |
|---|---|
| **Hostname** | fims-db02 |
| **Role** | Database standby |
| **Virtual CPU** | 8 cores |
| **RAM** | 64 GB |
| **Disk 1 (System)** | 32 GB |
| **Disk 2 (Data)** | 150 GB |
| **Operating System** | Ubuntu Server 24.04 LTS |
| **Services** | PostgreSQL 17 (Standby) |
| **Purpose** | Standby database, read operations, failover |
| **Replication** | Streaming replication from fims-db01 |

---

### VM 6: Redis Cache (fims-redis01)

| Specification | Value |
|---|---|
| **Hostname** | fims-redis01 |
| **Role** | Login sessions |
| **Virtual CPU** | 2 cores |
| **RAM** | 8 GB |
| **Disk 1 (System)** | 32 GB |
| **Disk 2 (Data)** | none |
| **Operating System** | Ubuntu Server 24.04 LTS |
| **Services** | Redis 8.12.2 (Session store) |
| **Purpose** | Session caching, login management, in-memory cache |
| **Storage Mode** | RDB snapshots to disk |

---

### VM 7: File Storage - S3/Garage (fims-files01)

| Specification | Value |
|---|---|
| **Hostname** | fims-files01 |
| **Role** | File storage (S3, Garage) |
| **Virtual CPU** | 4 cores |
| **RAM** | 8 GB |
| **Disk 1 (System)** | 32 GB |
| **Disk 2 (Data)** | 500 GB |
| **Operating System** | Ubuntu Server 24.04 LTS |
| **Services** | Garage (S3-compatible object storage) |
| **Purpose** | Document storage, file archival, uploads, S3-compatible API |
| **Storage Type** | Object storage (S3-compatible) |
| **Access Method** | S3 API, HTTP/REST |
| **Accessed By** | fims-app01, fims-app02 |

---

### VM 8: Backup Server (fims-bkp01)

| Specification | Value |
|---|---|
| **Hostname** | fims-bkp01 |
| **Role** | Backups |
| **Virtual CPU** | 4 cores |
| **RAM** | 16 GB |
| **Disk 1 (System)** | 32 GB |
| **Disk 2 (Data)** | 1.3 TB |
| **Storage Note** | On different physical disks from other VMs if possible |
| **Operating System** | Ubuntu Server 24.04 LTS |
| **Services** | Backup agent (pg_dump), rsync, cron jobs |
| **Purpose** | Database backups, file backups, disaster recovery |
| **Backup Retention** | 30 days on-site, 90 days off-site |

---

### VM 9: EMQX Notifications (fims-emqx01)

| Specification | Value |
|---|---|
| **Hostname** | fims-emqx01 |
| **Role** | Notifications (EMQX) |
| **Virtual CPU** | 4 cores |
| **RAM** | 8 GB |
| **Disk 1 (System)** | 32 GB |
| **Disk 2 (Data)** | none |
| **Operating System** | Ubuntu Server 24.04 LTS |
| **Services** | EMQX 6.3.3 LTS (Message broker) |
| **Purpose** | Real-time messaging, event distribution, notifications |
| **MQTT Port** | 1883 (default) |
| **Admin Dashboard** | 18083 |

---

## VM Summary

```
┌─────────────────┬────────┬─────────┬──────────────┬─────────────────┐
│ Hostname        │ Role   │ vCPU    │ RAM          │ Disk Total      │
├─────────────────┼────────┼─────────┼──────────────┼─────────────────┤
│ fims-lb01      │ LB     │ 2       │ 4 GB         │ 32 GB           │
│ fims-app01     │ App    │ 8       │ 24 GB        │ 64 GB           │
│ fims-app02     │ App    │ 8       │ 24 GB        │ 64 GB           │
│ fims-db01      │ DB-1   │ 8       │ 64 GB        │ 182 GB          │
│ fims-db02      │ DB-2   │ 8       │ 64 GB        │ 182 GB          │
│ fims-redis01   │ Redis  │ 2       │ 8 GB         │ 32 GB           │
│ fims-files01   │ Files  │ 4       │ 8 GB         │ 532 GB          │
│ fims-bkp01     │ Backup │ 4       │ 16 GB        │ 1.332 TB        │
│ fims-emqx01    │ EMQX   │ 4       │ 8 GB         │ 32 GB           │
├─────────────────┼────────┼─────────┼──────────────┼─────────────────┤
│ TOTAL           │        │ 48      │ 220 GB       │ ~1.2 TB + 1.3TB │
└─────────────────┴────────┴─────────┴──────────────┴─────────────────┘
```

---

## Application Specifications

| Component | Specification | Version | Hosted On |
|---|---|---|---|
| **Load Balancer** | nginx / HAProxy | Latest | fims-lb01 |
| **Web Server** | nginx | 1.30.9 Stable | fims-lb01 |
| **Application Runtime** | PHP with FPM | 8.4.28 | fims-app01, fims-app02 |
| **JavaScript Runtime** | Node.js | 24.24.0 LTS | fims-app01, fims-app02 |
| **Connection Pooling** | PgBouncer | 1.26.1 | fims-app01, fims-app02 |
| **Primary Database** | PostgreSQL | 17 | fims-db01, fims-db02 |
| **Cache System** | Redis | 8.12.2 | fims-redis01 |
| **File Storage** | Garage (S3-compatible) | Latest | fims-files01 |
| **Report Engine** | html2pdf, wkhtmltopdf | Latest | fims-app01, fims-app02 |
| **Message Broker** | EMQX (MQTT) | 6.3.3 LTS | fims-emqx01 |

---

## Database Specifications (PostgreSQL)

### PostgreSQL Configuration (Optimized for 250 Concurrent Users)

| Parameter | Specification | Note |
|---|---|---|
| **Version** | PostgreSQL 18.7 | Latest stable release |
| **Port** | 5432 | Standard port |
| **Encoding** | UTF-8 | Unicode support |
| **shared_buffers** | 16 GB | 25% of 64GB RAM |
| **effective_cache_size** | 48 GB | Optimizer hint (75% of RAM) |
| **work_mem** | 512 MB | Per operation |
| **maintenance_work_mem** | 4 GB | VACUUM, CREATE INDEX |
| **max_connections** | 350 | Support 250+ concurrent users |
| **max_prepared_transactions** | 300 | Connection pool support |
| **wal_level** | replica | Streaming replication |
| **log_min_duration_statement** | 1000 | Log slow queries >1s |
| **Replication Type** | Streaming replication | Primary → Standby |
| **Primary Host** | fims-db01 | Write operations |
| **Standby Host** | fims-db02 | Read operations, failover |

---

### PgBouncer Connection Pooling (Installed on App Servers)

**Location:** fims-app01 and fims-app02

| Parameter | Specification | Purpose |
|---|---|---|
| **PgBouncer Version** | 1.26.1 | Latest stable version |
| **Listen Port** | 6432 | Connection pool port |
| **Pool Mode** | transaction | Per-transaction pooling |
| **Max Client Connections** | 1000 | Maximum client connections |
| **Default Pool Size** | 30 | Connections per database |
| **Min Pool Size** | 15 | Minimum idle connections |
| **Reserve Pool Size** | 10 | Emergency connections |
| **Reserve Pool Timeout** | 5 seconds | Failover timeout |
| **Server Lifetime** | 3600 | Connection recycle (seconds) |

**Benefit:** Reduces actual DB connections: 250+ users → ~60-80 pooled connections

---

## Performance Optimization Specifications

### PHP-FPM Configuration (fims-app01, fims-app02)

| Parameter | Specification | Note |
|---|---|---|
| **Process Manager** | dynamic | Dynamic spawning |
| **pm.max_children** | 150 | Max child processes (24GB RAM) |
| **pm.start_servers** | 40 | Initial servers |
| **pm.min_spare_servers** | 20 | Minimum idle |
| **pm.max_spare_servers** | 80 | Maximum idle |
| **pm.max_requests** | 1000 | Recycle requests |
| **Memory Limit** | 128 MB | Per-process limit |
| **Request Timeout** | 60 seconds | Max execution time |
| **Listen Backlog** | 65535 | Queue size |

**Calculation:** 150 processes × 128MB = 19.2GB (safe within 24GB allocation)

---

### Redis Configuration (fims-redis01)

| Parameter | Specification | Purpose |
|---|---|---|
| **Max Memory** | 6 GB | 75% of 8GB RAM |
| **Maxmemory Policy** | allkeys-lru | Eviction strategy (Least Recently Used) |
| **Timeout** | 300 seconds | Key expiration |
| **Databases** | 16 | Namespace isolation |
| **Persistence** | RDB snapshots | Scheduled saves (daily) |
| **Replication** | Master (single instance) | Session store primary |
| **AOF** | Optional | Append-only file for durability |

**Benefit:** 
- Stores all user sessions (250 users × ~5KB = 1.25MB)
- Caches frequently accessed data
- Reduces database load by ~60%

---

### Garage (S3-Compatible) File Storage Configuration (fims-files01)

| Parameter | Specification | Purpose |
|---|---|---|
| **Service** | Garage S3-compatible object storage | S3 API compatibility |
| **Storage Capacity** | 500 GB | Total file storage |
| **API Endpoint** | http://fims-files01:3900 | S3 API access |
| **Admin Port** | 3903 | Admin interface |
| **Performance** | 1 Gbps network | Between app and storage |
| **Access Control** | S3 IAM policies | Fine-grained permissions |
| **Replication** | 1x (single node) | Current setup |
| **Backup** | Daily backup to fims-bkp01 | Via S3 sync / s3cmd |
| **Clients** | fims-app01, fims-app02 | App servers access via S3 API |

**Use Cases:**
- Document uploads (PDF, Excel reports)
- Voucher attachments
- Audit trail files
- Generated reports
- Large file archival

**Benefits:**
- S3-compatible API (portable to AWS S3, MinIO, Wasabi)
- Object versioning support
- Easy scaling via additional Garage nodes

---

### Backup Strategy (fims-bkp01)

| Backup Type | Frequency | Retention | Destination |
|---|---|---|---|
| **Full Database Dump** | Daily @ 02:00 | 30 days on-site | 1.3 TB HDD |
| **WAL Archival** | Continuous | 7 days | Local backup disk |
| **NFS Files** | Daily @ 03:00 | 30 days on-site | Backup disk |
| **Off-site Sync** | Weekly | 90 days off-site | Cloud or remote DC |
| **DR Drill** | Quarterly | Documented | Test restore |

**Storage Breakdown (1.3 TB):**
- PostgreSQL backups: 500 GB (30 days)
- NFS backups: 300 GB (30 days)
- WAL archives: 200 GB (7 days)
- Spare capacity: 300 GB

---

## Monitoring & Resource Allocation

### CPU & Memory Targets

| Component | Metric | Target | Alert Level |
|---|---|---|---|
| **fims-app01 / app02** | CPU Utilization | <70% | Warning >80%; Critical >95% |
| **fims-app01 / app02** | Memory Usage | <80% (19.2GB / 24GB) | Warning >85%; Critical >95% |
| **fims-db01 / db02** | CPU Utilization | <60% | Warning >75%; Critical >90% |
| **fims-db01 / db02** | Memory Usage | <75% (48GB / 64GB) | Warning >85%; Critical >95% |
| **fims-redis01** | Memory Usage | <75% (6GB / 8GB) | Warning >85%; Critical >95% |
| **fims-nfs01** | Disk Usage | <85% (425GB / 500GB) | Warning >90%; Critical >98% |
| **fims-bkp01** | Disk Usage** | <85% (1.1TB / 1.3TB) | Warning >90%; Critical >98% |

### Database Performance Targets

| Metric | Target | Alert Level |
|---|---|---|
| **DB Connections** | <300 (of 350) | Warning >320; Critical >340 |
| **Query Execution Time (P95)** | <1000ms | Warning >1500ms |
| **Replication Lag** | <5 seconds | Warning >15s; Critical >60s |
| **Cache Hit Ratio (Redis)** | >80% | Warning <70%; Critical <50% |
| **NFS Response Time** | <50ms | Warning >100ms |

### Application Performance Targets

| Metric | Target | Alert Level |
|---|---|---|
| **Response Time (P95)** | <500ms | Warning >1000ms |
| **HTTP Error Rate (5xx)** | <0.5% | Warning >1%; Critical >5% |
| **API Availability** | >99.5% | Critical <99% |
| **PHP-FPM Idle Processes** | >10 | Warning <5 |

---

## Network Configuration

### IP Address Allocation (Example)

| Hostname | Role | IP Address | Network | Purpose |
|---|---|---|---|---|
| fims-lb01 | Load Balancer | 192.168.1.10 | 192.168.1.0/24 | Public entry point |
| fims-app01 | App Server | 192.168.2.10 | 192.168.2.0/24 | API tier |
| fims-app02 | App Server | 192.168.2.11 | 192.168.2.0/24 | API tier |
| fims-db01 | Database | 192.168.3.10 | 192.168.3.0/24 | Database tier |
| fims-db02 | Database | 192.168.3.11 | 192.168.3.0/24 | Database tier |
| fims-redis01 | Redis | 192.168.4.10 | 192.168.4.0/24 | Cache tier |
| fims-files01 | File Storage (S3) | 192.168.5.10 | 192.168.5.0/24 | Storage tier |
| fims-bkp01 | Backup | 192.168.6.10 | 192.168.6.0/24 | Backup tier |
| fims-emqx01 | EMQX | 192.168.7.10 | 192.168.7.0/24 | Message broker |

---

## Scaling Information

### Horizontal Scaling (Backend/API Tier)
- Add more fims-appXX VMs behind load balancer
- Each VM: 8 vCPU, 24GB RAM, 64GB SSD
- Load balancer automatically distributes traffic
- Max recommended: 3-4 app servers

### Vertical Scaling (Database Tier)
- Increase CPU/RAM on primary DB (fims-db01)
- Automatically replicated to standby (fims-db02)
- Keep both at same specs
- Current: 8 vCPU, 64GB RAM (good for 250 users)

### Storage Scaling (NFS)
- Expandable from 500GB to 1-2TB via additional drives
- RAID configuration for reliability
- Monitor disk usage weekly

### Backup Scaling (fims-bkp01)
- Current: 1.3 TB capacity
- If needed, add external storage or cloud backup
- Recommended: Keep 90-day retention

---

## Architecture Diagram

```
┌─────────────────────────────────────────────────┐
│          INTERNET / USERS                       │
└──────────────────┬──────────────────────────────┘
                   │
                   ▼
        ┌────────────────────┐
        │   fims-lb01       │
        │  Load Balancer     │
        │  (2 CPU, 4GB)      │
        └────────┬───────────┘
                 │
     ┌───────────┴───────────┐
     │                       │
     ▼                       ▼
┌─────────────┐         ┌─────────────┐
│fims-app01  │         │fims-app02  │
│ App Server  │         │ App Server  │
│(8 CPU,24GB) │         │(8 CPU,24GB) │
└──────┬──────┘         └────────┬────┘
       │                        │
       └────────────┬───────────┘
                    │
     ┌──────────┬───┼───┬──────────┐
     │          │   │   │          │
     ▼          ▼   ▼   ▼          ▼
 ┌────────┐ ┌─────────┐ ┌───────┐ ┌───────┐
 │fims-  │ │fims-   │ │fims- │ │fims- │
 │db01    │ │redis01  │ │files01│ │emqx01 │
 │Primary │ │Sessions │ │S3/Gge │ │Notify │
 │64GB    │ │8GB      │ │500GB  │ │8GB    │
 └───┬────┘ └─────────┘ └───────┘ └───────┘
     │
     ▼
 ┌────────┐
 │fims-  │
 │db02    │
 │Standby │
 │64GB    │
 └────────┘
     │
     ▼
 ┌────────┐
 │fims-  │
 │bkp01   │
 │Backups │
 │1.3 TB  │
 └────────┘
```

---

## Summary: 250 Concurrent Users Support

✅ **Load Balancer (fims-lb01):** 2 CPU / 4GB sufficient for load distribution  
✅ **App Servers (fims-app01/02):** 2× (8 CPU / 24GB) = 16 CPU / 48GB total → Can handle 250 users  
✅ **Database (fims-db01/02):** 2× (8 CPU / 64GB) with 350 max connections → Optimal for 250 users  
✅ **Redis Cache (fims-redis01):** 8GB session store → Supports all 250 user sessions + application cache  
✅ **File Storage (fims-files01):** 500GB Garage S3-compatible → Sufficient for uploads, documents, reports  
✅ **Backup (fims-bkp01):** 1.3TB on separate physical disks → 30-day retention for all data  
✅ **EMQX (fims-emqx01):** 4 CPU / 8GB → Handles real-time notifications for 250+ users  

**Final Infrastructure Summary:**
- **Total VMs:** 9
- **Total vCPU:** 48 cores
- **Total RAM:** 220 GB
- **VM Disk:** ~1.2 TB
- **Backup Disk:** 1.3 TB (on different physical disks)
- **Total Storage Capacity:** ~2.5 TB

---

