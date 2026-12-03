---
title: SQL lives in gateway classes
status: proven
whose_move: rob
check: mlaphp_sql_in_gateways
---
Chapter 8. Page scripts do not hold SQL. Each query moves into a method on a
gateway class for its table (or group of tables), and the page script calls
that method. The SQL keeps its behaviour exactly; this step is a move, not a
rewrite.

A gateway is an object, not a class of static methods. It takes the database
connection in its constructor and its queries are instance methods; the page
script makes the gateway and calls it. The book builds every gateway that way
and says, in chapter 4, "I recommend instance methods over static ones": they
give a constructor and are easier to test. Gateways are grouped by what they
hold (`Comments\CommentsGateway`), not in one `Gateway` namespace, and method
names follow whatever the codebase already uses (`get`, `find`, `select`):
"While the method name itself does not matter, consistency-of-naming does."
A site that already has gateway classes adds to them in their own style.

The check counts `->prepare(`, `->query(`, `->exec(` and `mysqli_query(`
calls in PHP files under `wwwroot/`. A site with no `wwwroot/` whose server
serves `public/` is read there instead. A site with neither does the
public-files step first.

## How to do it

This step is Rob's: how code is grouped and named is a matter of taste, so
an agent never does it alone. With Rob, one group at a time:

1. The tests step comes first: moving a query without a test that runs it
   is how a typo reaches production. List the calls:
   `tools/site-standards/checks/mlaphp_sql_in_gateways.sh <repo>` names the
   first; `git ls-files -z 'wwwroot/**/*.php' | xargs -0 grep -nE -e
   '->(prepare|query|exec)\s*\(|mysqli_query\s*\('` lists them all
   (`public/` in place of `wwwroot/` on a site that has only that).
2. The agent proposes a shape for one group: the gateway class for its table
   (instance methods, the connection passed to the constructor), its method
   names in the codebase's existing style, and what each returns, with the
   SQL copied exactly. Rob picks or changes it.
3. Do that group in its own commits, run the suite, and deploy before the
   next group.

**A fix chosen once can be ported.** When the same code sits on many sites
(usually because it came from the new-DH-user-site template), the fix Rob
chose on the first site is written up as a step of its own, placed before
this one, with `whose_move: agent` and a check for exactly that code. That
mini-step is then done on the other sites without Rob, and this step stays
his for whatever is left.
