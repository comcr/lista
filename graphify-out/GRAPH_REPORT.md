# Graph Report - .  (2026-07-14)

## Corpus Check
- Corpus is ~10,455 words - fits in a single context window. You may not need a graph.

## Summary
- 45 nodes · 46 edges · 13 communities (8 shown, 5 thin omitted)
- Extraction: 78% EXTRACTED · 22% INFERRED · 0% AMBIGUOUS · INFERRED: 10 edges (avg confidence: 0.77)
- Token cost: 91,360 input · 0 output

## Community Hubs (Navigation)
- Query & Traversal Tools
- Full Pipeline & Core Concepts
- Update, Health & Merge Safeguards
- Extraction Spec & Rubric
- CLAUDE.md Integration & Hooks
- GitHub Clone & Cross-Repo Merge
- URL Ingest & Watch Mode
- Media Transcription & God Nodes
- CLAUDE.md Skill Triggers
- Token Reduction Benchmark
- FalkorDB Export
- MCP Stdio Server
- Neo4j Export

## God Nodes (most connected - your core abstractions)
1. `graphify Full Pipeline (Steps 0-9)` - 17 edges
2. `Extraction Subagent Prompt Template` - 5 edges
3. `--update Incremental Re-extraction` - 5 edges
4. `Constrained Query Vocabulary Expansion` - 4 edges
5. `## graphify Project Instructions Section` - 3 edges
6. `Update-After-Edit Rule` - 3 edges
7. `/graphify add <url>` - 3 edges
8. `graphify merge-graphs` - 3 edges
9. `graphify hook install (post-commit)` - 3 edges
10. `save-result Work-Memory Feedback Loop` - 3 edges

## Surprising Connections (you probably didn't know these)
- `graphify hook install (post-commit)` --semantically_similar_to--> `Update-After-Edit Rule`  [INFERRED] [semantically similar]
  .claude/skills/graphify/references/hooks.md → CLAUDE.md
- `Update-After-Edit Rule` --conceptually_related_to--> `--update Incremental Re-extraction`  [INFERRED]
  CLAUDE.md → .claude/skills/graphify/references/update.md
- `graphify claude install (CLAUDE.md Integration)` --shares_data_with--> `## graphify Project Instructions Section`  [INFERRED]
  .claude/skills/graphify/references/hooks.md → CLAUDE.md
- `Query-First Rule for Codebase Questions` --conceptually_related_to--> `Constrained Query Vocabulary Expansion`  [INFERRED]
  CLAUDE.md → .claude/skills/graphify/references/query.md
- `Node ID Format Rule` --rationale_for--> `graphify Full Pipeline (Steps 0-9)`  [INFERRED]
  .claude/skills/graphify/references/extraction-spec.md → .claude/skills/graphify/SKILL.md

## Hyperedges (group relationships)
- **Data Integrity Safeguards** — claude_skills_graphify_skill_shrink_guard, claude_skills_graphify_skill_graph_health_check, claude_skills_graphify_references_update_build_merge [INFERRED 0.80]
- **CLAUDE.md Auto-Integration Flow** — claude_skills_graphify_references_hooks_post_commit_hook, claude_skills_graphify_references_hooks_claude_md_integration, claude_graphify_section, claude_claude_claude_graphify_trigger [INFERRED 0.75]
- **Query Answer Flow Family** — claude_skills_graphify_references_query_vocab_expansion, claude_skills_graphify_references_query_bfs, claude_skills_graphify_references_query_dfs, claude_skills_graphify_references_query_save_result [EXTRACTED 1.00]

## Communities (13 total, 5 thin omitted)

### Community 0 - "Query & Traversal Tools"
Cohesion: 0.29
Nodes (7): Query-First Rule for Codebase Questions, BFS Traversal Mode, DFS Traversal Mode, /graphify explain, /graphify path, save-result Work-Memory Feedback Loop, Constrained Query Vocabulary Expansion

### Community 1 - "Full Pipeline & Core Concepts"
Cohesion: 0.29
Nodes (7): Wiki Export (--wiki), Community Detection / Clustering, --mode deep Flag, Fast Path for Existing Graph, Gemini Semantic Extraction Backend, Honesty Rules, graphify Full Pipeline (Steps 0-9)

### Community 2 - "Update, Health & Merge Safeguards"
Cohesion: 0.33
Nodes (6): build_merge (edge-direction-preserving merge), --cluster-only, graph_diff Reporting, --update Incremental Re-extraction, Graph Health Check (Step 4.5), Shrink Guard (#479)

### Community 3 - "Extraction Spec & Rubric"
Cohesion: 0.40
Nodes (5): Confidence Score Rubric, Hyperedges Rule, Node ID Format Rule, Semantically-Similar-To Edge Rule, Extraction Subagent Prompt Template

### Community 4 - "CLAUDE.md Integration & Hooks"
Cohesion: 0.67
Nodes (4): ## graphify Project Instructions Section, graphify claude install (CLAUDE.md Integration), graphify hook install (post-commit), Update-After-Edit Rule

### Community 5 - "GitHub Clone & Cross-Repo Merge"
Cohesion: 0.50
Nodes (4): graphify clone <url>, Cross-Repo Graph Merge, graphify merge-graphs, Monorepo Multi-Subfolder Flow

### Community 6 - "URL Ingest & Watch Mode"
Cohesion: 0.67
Nodes (3): /graphify add <url>, graphify.ingest.ingest, --watch Folder Watcher

### Community 7 - "Media Transcription & God Nodes"
Cohesion: 0.67
Nodes (3): Domain-Hint Prompt Generation from God Nodes, Whisper Transcription Step, God Nodes

## Knowledge Gaps
- **20 isolated node(s):** `/graphify Slash Command Trigger`, `Community Detection / Clustering`, `--mode deep Flag`, `Gemini Semantic Extraction Backend`, `--watch Folder Watcher` (+15 more)
  These have ≤1 connection - possible missing edges or undocumented components.
- **5 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `graphify Full Pipeline (Steps 0-9)` connect `Full Pipeline & Core Concepts` to `Query & Traversal Tools`, `Update, Health & Merge Safeguards`, `Extraction Spec & Rubric`, `CLAUDE.md Integration & Hooks`, `GitHub Clone & Cross-Repo Merge`, `URL Ingest & Watch Mode`, `Media Transcription & God Nodes`, `CLAUDE.md Skill Triggers`?**
  _High betweenness centrality (0.724) - this node is a cross-community bridge._
- **Why does `Constrained Query Vocabulary Expansion` connect `Query & Traversal Tools` to `Full Pipeline & Core Concepts`?**
  _High betweenness centrality (0.226) - this node is a cross-community bridge._
- **Why does `--update Incremental Re-extraction` connect `Update, Health & Merge Safeguards` to `Full Pipeline & Core Concepts`, `CLAUDE.md Integration & Hooks`?**
  _High betweenness centrality (0.144) - this node is a cross-community bridge._
- **Are the 2 inferred relationships involving `--update Incremental Re-extraction` (e.g. with `--cluster-only` and `Update-After-Edit Rule`) actually correct?**
  _`--update Incremental Re-extraction` has 2 INFERRED edges - model-reasoned connections that need verification._
- **What connects `/graphify Slash Command Trigger`, `Community Detection / Clustering`, `--mode deep Flag` to the rest of the system?**
  _20 weakly-connected nodes found - possible documentation gaps or missing edges._