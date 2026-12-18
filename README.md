# Hybrid Cloud-Native Application Platform

Containerised delivery of four business applications on a self-managed **K3s** cluster on **AWS EC2**, with an automated **GitHub Actions** pipeline, **AWS Systems Manager** access and **Amazon S3** database backups.

> Cloud Native Development & DevOps Track, DESC Shankar
> Built as a simulated procurement exercise (RFP No. DESC/SKR/2026/012) by *CloudBridge Technologies (Simulated)*. This repository supports the Technical Proposal (Volume 1).

---

## Contents

- [Overview](#overview)
- [Applications](#applications)
- [Architecture](#architecture)
- [Technology stack](#technology-stack)
- [CI/CD pipeline](#cicd-pipeline)
- [Storage and backup](#storage-and-backup)
- [Security](#security)
- [High availability](#high-availability)
- [Run an application locally](#run-an-application-locally)
- [Deploy to the cluster](#deploy-to-the-cluster)
- [Project status](#project-status)
- [Known limitations](#known-limitations)
- [Team](#team)

---

## Overview

The Digital Economy & Skill Center (DESC) ran four applications on hand-built virtual machines: releases were copied by hand, servers drifted apart, and recovery depended on one person's memory.

This project replaces that with:

- **Containers**: one purpose-written Dockerfile per application, images published to Docker Hub.
- **Declarative Kubernetes configuration**: everything is a YAML manifest in Git.
- **An automated release pipeline**: build, publish and deploy on every change to `main`, with rolling updates.
- **Key-free access**: AWS Systems Manager instead of open SSH, IAM roles instead of long-lived AWS keys.
- **Off-cluster backups**: database dumps copied to Amazon S3.

Design goals: repeatability, resilience, security, recoverability, affordability and transferability to Center staff.

## Applications

| Application | Docker Hub image | Local test port | Function |
|---|---|---|---|
| Library Management | `zuhrarehman/library-management-app` | 8083 | Books, members and loans |
| Student Info System | `sajjadkhan/student-info-system` | TBC | Student records |
| Inventory Management | `zuhrarehman/inventory-management` | 8082 | Products, stock levels, valuation |
| Expense Tracking (Spendwise) | `zuhrarehman/expense-tracking` | 8081 | Income, expenses, category breakdown |

Example stack for the images: PHP 8.2 with Apache, the PostgreSQL PDO driver and the Apache rewrite module.

## Architecture

```mermaid
flowchart LR
    Dev[Developer] -->|push to main| GH[GitHub repository]
    GH --> GA[GitHub Actions]
    GA -->|build and push images| DH[(Docker Hub)]
    GA -->|deploy via kubeconfig| M

    User[Users] -->|HTTP / HTTPS| IGW[Internet gateway]

    subgraph AWS["AWS ap-south-1 (Mumbai) - VPC"]
        IGW --> M["K3s server node<br/>Traefik ingress"]
        M --> W1["Worker 1<br/>application pods"]
        M --> W2["Worker 2<br/>application and database pods"]
        W2 -.->|database dumps| S3[(Amazon S3 backup bucket)]
    end

    DH -.->|image pull| W1
    DH -.->|image pull| W2
    SSM[AWS Systems Manager] -.->|admin shell, no SSH| M
```

| Layer | Component | Role |
|---|---|---|
| Source and CI/CD | GitHub repository and GitHub Actions | Holds code and manifests, builds images, triggers deployment on changes to `main` |
| Image registry | Docker Hub | Hosts images pulled by the cluster at deploy time |
| Network | VPC in `ap-south-1`, internet gateway, security group | Opens only 80, 443 and 6443 |
| Control plane | K3s server node with Traefik | Kubernetes API and ingress controller |
| Workloads | Two K3s worker nodes | Application pods and database pods |
| Access | AWS Systems Manager (SSM) | Administrative shell without SSH port 22 |
| Identity | IAM roles | Separate roles for EC2 (SSM and S3) and for the GitHub Actions deployment |
| Backup | Amazon S3 bucket | Off-cluster database backups, reachable only through the instance IAM role |

**Environments**

- **Production**: K3s on AWS EC2 (1 server + 2 workers), Mumbai region.
- **Development and staging**: three-server K3s cluster on the Center's ESXi hosts. The same manifests and pipeline logic apply to both environments.

### Why K3s on EC2 and not EKS?

K3s is a lightweight, CNCF-certified Kubernetes distribution shipped as a single binary. It uses far less memory than a full control plane, installs in minutes and is the same software on the Center's own servers and on AWS. Amazon EKS charges a recurring fee per control plane and still needs worker nodes, which would be a large share of the bill on three small instances. The managed alternative (EKS + RDS + load balancer) is documented as *Option B* in the Financial Proposal.

| Aspect | K3s on EC2 (this repo) | Option B (EKS + RDS + load balancer) |
|---|---|---|
| Recurring cloud cost | Low, three small instances | Higher |
| Control-plane operation | Done by the team under support | Operated by AWS |
| Database recovery | Backup-based, node-bound volumes | Managed backups and multi-zone failover |
| Portability | Same stack on ESXi and AWS | Tied to AWS-specific services |

## Technology stack

| Area | Tools |
|---|---|
| Orchestration | K3s (Kubernetes), Traefik ingress |
| Containers | Docker, Docker Hub |
| CI/CD | GitHub Actions |
| Cloud | AWS EC2, VPC, IAM, Systems Manager, S3 (region `ap-south-1`) |
| Configuration | Kubernetes manifests, Secrets, ConfigMaps |
| Applications | PHP 8.2 / Apache, PostgreSQL |

## CI/CD pipeline

Building an image and changing the cluster are separate, auditable steps.

| Stage | What happens | Control |
|---|---|---|
| 1. Commit | Developer pushes to `main` | Branch protection, review |
| 2. Build | GitHub Actions builds each Docker image | Reproducible build from the Dockerfile in Git |
| 3. Publish | Images are pushed to Docker Hub | `DOCKER_USERNAME` and `DOCKER_PASSWORD` held as encrypted repository secrets |
| 4. Deploy | A second workflow (`cd-eks.yml`, triggered when the first completes) applies the manifests through the master node | AWS access through the `CloudSpark-GitHubActions-CD` role (OIDC); cluster access through the `KUBECONFIG_B64` secret |
| 5. Roll out | Kubernetes performs a rolling update | Old pods stay in service until new pods are ready |

> **Naming note:** `cd-eks.yml` is a file name inherited from an earlier template. It deploys to the K3s cluster, not to Amazon EKS.

### Required GitHub secrets

| Secret | Purpose |
|---|---|
| `DOCKER_USERNAME` | Docker Hub account used to push images |
| `DOCKER_PASSWORD` | Docker Hub password or access token |
| `KUBECONFIG_B64` | Base64-encoded kubeconfig used by the deploy workflow |

## Storage and backup

- Databases run in the cluster as Kubernetes **StatefulSets**, each claiming a PersistentVolume.
- Volumes come from K3s's built-in **Local Path Provisioner**. On AWS the node disk is an EBS gp3 volume, so data lives on EBS-backed capacity.
- The EBS CSI driver and Amazon EFS are **deliberately not deployed**. None of the four applications needs shared read-write files across pods, and the databases are small.
- Database dumps are produced on a schedule and copied to an **Amazon S3** bucket in `ap-south-1`. The instances write through an IAM role, so no access keys are stored on servers or in the repository.

**Data migration approach:** (1) dump the existing database, (2) restore it into the new StatefulSet, (3) verify record counts and application behaviour before retiring the old server.

## Security

| Area | Control | Threat addressed |
|---|---|---|
| Network | Security group allows only ports 80, 443 and 6443; port 22 closed | Exposure of administrative services |
| Remote access | AWS Systems Manager sessions, no SSH keys | Credential theft, brute force |
| Identity | Least-privilege IAM roles, federated (OIDC) deployment role | Leaked long-lived AWS access keys |
| Secrets | Kubernetes Secrets and GitHub encrypted secrets, nothing hard-coded | Credentials in source control or images |
| Supply chain | Images built only by the pipeline from reviewed code | Unreviewed or manually built images |
| Data protection | Off-cluster backups to S3 under a dedicated role | Data loss from node failure |
| Isolation | Dedicated namespace for the applications | Cross-workload interference |

**IAM roles**

- `CloudSpark-EC2-SSM-Role`: lets instances register with Systems Manager.
- `CloudSpark-GitHubActions-CD`: assumed by the deployment pipeline through OIDC, so GitHub holds no AWS access key.
- `ec2-s3-role`: gives the instances access to the backup bucket only.

**Current state and hardening plan.** In the working prototype the pipeline reaches the cluster through a Base64-encoded kubeconfig stored as an encrypted GitHub secret, and port 6443 is open to the internet. Planned hardening: replace the kubeconfig with a scoped, short-lived service-account token, restrict port 6443 to the deployment path and trusted networks, and add image vulnerability scanning to the pipeline.

## High availability

HA operates at the application tier. Applications run with multiple replicas across two workers. If a worker fails, Kubernetes reschedules the affected pods on the remaining worker and Traefik routes traffic to healthy pods.

| Failure | Response | Status |
|---|---|---|
| One worker node stops | Pods rescheduled, remaining replicas keep serving | Tested (add evidence) |
| Application pod crashes | Deployment controller recreates it | Built-in |
| Bad release | Readiness checks fail, rolling update stops, previous version stays in service | Built-in |
| Database node lost | Restore latest S3 backup on the surviving node | Procedure defined, restore drill planned |
| Control-plane node lost | Running pods continue; rebuild server from automation and restore | Known single point of failure |

## Run an application locally

Each application can be built and tested on a workstation before it reaches the cluster. Replace the port with the one from the [applications table](#applications).

```bash
# Run a published image (example: Library Management)
docker run -d --name library -p 8083:80 zuhrarehman/library-management-app

# Open http://localhost:8083
```

To build from source, run `docker build` inside the application's folder (where its Dockerfile lives) and tag it with the matching Docker Hub repository name.

> The applications expect a PostgreSQL database. Provide the connection settings through environment variables as defined in each application's configuration.

## Deploy to the cluster

Deployment is normally automatic: push to `main` and the workflows build, publish and deploy.

To inspect or deploy manually from a machine that has the cluster's kubeconfig:

```bash
# Apply the manifests
kubectl apply -f <manifests-folder>/

# Check the platform
kubectl get nodes
kubectl get pods -n hybrid-app -o wide
kubectl get ingress -n hybrid-app
```

Administrative shell access to the nodes goes through AWS Systems Manager Session Manager. SSH (port 22) is closed.

## Project status

<!-- Update these checkboxes to match the real state before you publish. -->

- [x] Four applications containerised, images on Docker Hub
- [x] Local validation: Library, Inventory and Expense
- [ ] Local validation: Student Info System
- [x] GitHub Actions build, publish and deploy workflows (green run)
- [x] K3s production cluster on AWS EC2 (1 server + 2 workers) with Traefik
- [x] SSM access, IAM roles, S3 backup bucket
- [ ] Ingress acceptance walk-through for all four applications
- [ ] High-availability test evidence (screenshots)
- [ ] Database restore drill from S3
- [ ] Production hardening: restrict port 6443, short-lived cluster credentials, image scanning, private registry, monitoring and alerting

## Known limitations

- **Database recovery is node-bound.** A Local Path volume is tied to its node. If a worker is lost, application pods reschedule automatically, but a database pod cannot start elsewhere with its original data. Recovery is restore-from-S3 onto the surviving node, with a recovery point equal to the backup interval. Shortening the backup interval or moving to a managed database (Option B) improves this.
- **The control plane is a single node.** Running pods continue if it is lost, but no new deployments or rescheduling happen until it is rebuilt.
- **Prototype scope.** The working implementation uses Docker Hub as the registry and demonstrates the core platform, pipeline, security and backup path. A private registry, monitoring and alerting, vulnerability scanning and scheduled restore drills are production items.

## Implementation plan

Delivery is planned over 15 weeks (plus a 2-week contingency buffer inside a 17-week limit), 181 man-days.

| Phase | Weeks | Man-days | Focus |
|---|---|---|---|
| C1 Design | 2 | 24 | Discovery, architecture and security design |
| C2 Foundation | 3 | 36 | AWS VPC, IAM, SSM, K3s clusters, backup bucket |
| C3 Pipelines | 3 | 33 | Repositories, CI and CD workflows, Docker Hub, secrets |
| C4 Migration | 5 | 63 | Containerise and deploy four applications, Traefik routing, data migration |
| C5 Harden and handover | 2 | 25 | HA tests, restore drills, hardening, training, SOPs, acceptance |

## Team

| Member | Role |
|---|---|
| Zuhra Rehman | Team Lead and Cloud Engineer: AWS infrastructure, containerisation, technical documentation |
| Sajjad Khan | Platform Architect: K3s, Kubernetes manifests, Traefik ingress, high-availability tests |
| Muhammad Ikram Usafzai | DevOps Engineer: GitHub Actions CI/CD, Docker Hub integration, deployment automation |
| Najla Amjad | Application Developer; Project and Finance Lead |

## Disclaimer

This is a **simulated procurement and training exercise**. CloudBridge Technologies is a fictional bidder. Generative AI (Claude, by Anthropic) was used to help draft and structure the project documentation; the team reviewed the content and is responsible for its accuracy.
