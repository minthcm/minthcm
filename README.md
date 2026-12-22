MintHCM logo



GitHub license GitHub tag (latest SemVer) Docker Pulls Discord

MintHCM is a free, AI-enabled open source HCM (Human Capital Management) system for organizations that care about their most valuable asset: people.

Show Image

🚀 Why MintHCM?

MintHCM is released under the AGPL-3.0 license. You can download, modify and use it with no license fees, and keep full control over your data, code and infrastructure.

🔓 Open source: AGPL-3.0, no gated features, no enterprise-only fork
🤖 AI-enabled today: an MCP server is part of the core since version 4.2.0
🏗️ Customizable: full access to the code and the data model, not only to configuration
🌍 Deploy where you want: on-premise or in any cloud, or start with MintHCM Cloud
🤖 AI in MintHCM

MintHCM is AI-enabled today: AI assistants can already work with it through its MCP (Model Context Protocol) server, part of the core since version 4.2.0.

🔗 MCP server (available): any MCP client, such as Claude, can search, count and read records, run reports, and create or update data. The assistant works under the permissions of the MintHCM account it signs in with, and requests go directly to your instance. See AI in MintHCM for setup.
🧠 AI Agents module (early stage, not released): agents defined as records, triggered by a record save or a status change.
🖥️ AG-UI (early stage, not released): a built-in chat that would drive the application.
🌐 Web MCP (proof of concept outside MintHCM): markup that would help browser agents read public pages.

MintHCM is moving towards a headless architecture, where the interface is one of several ways to use the system. Read more: Headless HCM.

MintHCM itself is developed with AI agents under a process with three human gates: plan approval, review before commit and acceptance testing. Read more: Agentic Engineering.

🚀 Deployment

Run MintHCM in the environment you choose:

🏢 On-premise infrastructure
☁️ Public cloud (AWS, Azure, GCP and others)
🔒 Private cloud
🔀 Hybrid environments
🌱 MintHCM Cloud, hosted for you
⚙️ Core Capabilities

MintHCM covers the employee lifecycle in more than fifty connected modules, including:

Recruitment & candidate management
Onboarding & offboarding
Employee profiles & employment history
Competences, skills & evaluations
Time and attendance tracking
Leave management
Performance and development management
Organizational structure management
Job descriptions & employer branding
Resources booking & workplace management
Travel & expenses
Reporting and analytics
iOS & Android mobile apps

MintHCM is soft-HR software: payroll is not included and is connected from another system.

🔌 Extensibility & Architecture
REST API for integrations
MCP server for AI assistants
Modular architecture
Custom workflows and business logic
Flexible data model
🎯 Who Is It For?

MintHCM is designed for:

Small and mid-sized organizations that want to own their HR data
Organizations that want to connect AI assistants to HR data under their own permissions
System integrators, implementation partners and development teams
🆓 Open Source

MintHCM is open source, giving you:

Full transparency
Freedom to modify and extend
Independence from vendors
Ability to build custom solutions

MintHCM is built on the open code of two business applications, SugarCRM Community Edition (now SugarAI) and SuiteCRM, and rebuilt as a dedicated HR system. The code of MintHCM remains open, and we welcome your contributions.



Show Image

This repository contains a source code of MintHCM system.

Installation 🖥

The installation process is described in this guide: minthcm.org/support/minthcm-installation-guide/

API 🧩

MintHCM is based on SuiteCRM, so the API is very similar. However there are a few important differences, that we covered in this guide: minthcm.org/support/how-to-use-mint-api/

Community and Contributions 🤝

MintHCM is built with and for its community: developers, HR professionals, system integrators, and open-source advocates worldwide. Be part of the conversation.

💬Join our Discord server
i18n 🌐
MintHCM is available in multiple languages and actively growing its global reach.
You can download and contribute your own translation packages via our Crowdin project
Do you have a problem? Maybe you'd like to ask us about something? ❌
❓ If you are looking for help, start a discussion.
🛠️ For installation or upgrade help, use Installation & upgrade.
🐛 If you found a bug, create a new issue on GitHub.
Requirements 💻

MintHCM requirements:

Linux or Windows machine running Apache2
PHP 8.2
MySQL 8.0 or MariaDB 10.5, 10.6, 10.10, 10.11
ElasticSearch 7.10+
All web browsers with Chromium and Firefox are supported by MintHCM.
Unfortunately, it doesn't support IE 😭
License 🌐

The MintHCM is released under the under terms of the GNU Affero General Public License Version 3.

Project Road Map

https://github.com/minthcm/minthcm/wiki/Road-Map
