#!/usr/bin/env node
/*
 * build-html.js: turns the Markdown docs into dark-themed HTML pages.
 *
 *     node docs/build-html.js
 *
 * README.md -> index.html, SETUP.md -> setup.html, API.md -> api.html, all styled by docs.css.
 * The Markdown files are the source: edit them, then run this again. No packages needed.
 * It understands the Markdown these docs use: headings, paragraphs, bold, italics, inline
 * code, links, images, nested lists, tables, block quotes, code blocks and rules. A line that starts
 * with an HTML tag, such as the centred logo at the top of each file, is copied over as it is.
 */
"use strict";

const fs = require("fs");
const path = require("path");

const DIR = __dirname;
const PAGES = [
    { md: "README.md", html: "index.html", nav: "User guide" },
    { md: "SETUP.md", html: "setup.html", nav: "Setup" },
    { md: "API.md", html: "api.html", nav: "API" }
];
const HTML_OF = Object.fromEntries(PAGES.map((p) => [p.md, p.html]));

function esc(text) {
    return text.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");
}

/** Links between the Markdown files point at their HTML pages instead. */
function mapHref(href) {
    const [file, hash] = href.split("#");
    if (HTML_OF[file]) {
        return HTML_OF[file] + (hash !== undefined ? "#" + hash : "");
    }
    return href;
}

/** Plain text of a heading, then GitHub's anchor rules, so links such as #1-logging-in keep working. */
function plain(markdown) {
    return markdown.replace(/!?\[([^\]]*)\]\([^)]*\)/g, "$1").replace(/[`*]/g, "");
}
function slug(text, used) {
    let id = plain(text).toLowerCase().replace(/[^\p{L}\p{N}\s_-]/gu, "").trim().replace(/\s/g, "-");
    if (used.has(id)) {
        let n = 1;
        while (used.has(id + "-" + n)) {
            n++;
        }
        id += "-" + n;
    }
    used.add(id);
    return id;
}

function inline(text) {
    const codes = [];
    let s = text.replace(/`([^`]+)`/g, (m, code) => {
        codes.push("<code>" + esc(code) + "</code>");
        return "\u0000" + (codes.length - 1) + "\u0000";
    });
    s = esc(s);
    s = s.replace(/!\[([^\]]*)\]\(([^)\s]+)\)/g, (m, alt, src) => `<img src="${src}" alt="${alt}" loading="lazy">`);
    s = s.replace(/\[([^\]]+)\]\(([^)\s]+)\)/g, (m, label, href) => `<a href="${mapHref(href)}">${label}</a>`);
    s = s.replace(/&lt;(https?:\/\/[^\s&]+)&gt;/g, (m, url) => `<a href="${url}">${url}</a>`);
    s = s.replace(/\*\*([^*]+)\*\*/g, "<strong>$1</strong>");
    s = s.replace(/(^|[^\w*])\*([^*\s][^*]*?)\*(?!\w)/g, "$1<em>$2</em>");
    return s.replace(/\u0000(\d+)\u0000/g, (m, n) => codes[Number(n)]);
}

const LIST = /^(\s*)([-*]|\d+\.)\s+(.*)$/;
const indentOf = (line) => line.match(/^\s*/)[0].length;
const isBlank = (line) => /^\s*$/.test(line);
const RAW_HTML = /^<(p|div|picture|img)\b/i;
const startsBlock = (line) => /^(#{1,6}\s|```|>|\||---+\s*$)/.test(line) || LIST.test(line) || RAW_HTML.test(line);

function blocks(lines, used) {
    const html = [];
    let i = 0;
    while (i < lines.length) {
        const line = lines[i];
        let m;
        if (isBlank(line)) {
            i++;
        } else if ((m = line.match(/^```(\w*)\s*$/))) {
            const code = [];
            i++;
            while (i < lines.length && !/^```\s*$/.test(lines[i])) {
                code.push(lines[i++]);
            }
            i++;
            html.push(`<pre><code${m[1] ? ` class="language-${m[1]}"` : ""}>${esc(code.join("\n"))}</code></pre>`);
        } else if ((m = line.match(/^(#{1,6})\s+(.*)$/))) {
            const level = m[1].length;
            const id = slug(m[2], used);
            html.push(`<h${level} id="${id}">${inline(m[2])}<a class="anchor" href="#${id}" aria-label="Link to this section">#</a></h${level}>`);
            i++;
        } else if (RAW_HTML.test(line)) {
            const raw = [];
            while (i < lines.length && !isBlank(lines[i])) {
                raw.push(lines[i++]);
            }
            html.push(raw.join("\n"));
        } else if (/^---+\s*$/.test(line)) {
            html.push("<hr>");
            i++;
        } else if (line.startsWith(">")) {
            const quoted = [];
            while (i < lines.length && lines[i].startsWith(">")) {
                quoted.push(lines[i++].replace(/^> ?/, ""));
            }
            html.push("<blockquote>" + blocks(quoted, used) + "</blockquote>");
        } else if (line.startsWith("|")) {
            const rows = [];
            while (i < lines.length && lines[i].startsWith("|")) {
                rows.push(lines[i++].trim().replace(/^\||\|$/g, "").split("|").map((c) => c.trim()));
            }
            const body = rows.slice(2).map((r) => "<tr>" + r.map((c) => `<td>${inline(c)}</td>`).join("") + "</tr>").join("\n");
            html.push("<table>\n<thead><tr>" + rows[0].map((c) => `<th>${inline(c)}</th>`).join("") + "</tr></thead>\n<tbody>\n" + body + "\n</tbody>\n</table>");
        } else if ((m = line.match(LIST))) {
            const indent = m[1].length;
            const ordered = /\d/.test(m[2]);
            const items = [];
            while (i < lines.length) {
                const mm = lines[i].match(LIST);
                if (!mm || mm[1].length !== indent || /\d/.test(mm[2]) !== ordered) {
                    break;
                }
                const contentIndent = indent + mm[2].length + 1;
                const item = [mm[3]];
                i++;
                while (i < lines.length) {
                    const l = lines[i];
                    if (isBlank(l)) {
                        let j = i;
                        while (j < lines.length && isBlank(lines[j])) {
                            j++;
                        }
                        if (j < lines.length && indentOf(lines[j]) >= contentIndent) {
                            item.push("");
                            i++;
                            continue;
                        }
                        break;
                    }
                    if (indentOf(l) >= contentIndent) {
                        item.push(l.slice(contentIndent));
                    } else if (!startsBlock(l)) {
                        item.push(l.trim()); // a wrapped line of the same item
                    } else {
                        break;
                    }
                    i++;
                }
                let inner = blocks(item, used);
                const single = inner.match(/^<p>([\s\S]*)<\/p>$/);
                if (single && !single[1].includes("<p>")) {
                    inner = single[1];
                }
                items.push("<li>" + inner + "</li>");
            }
            html.push((ordered ? "<ol>" : "<ul>") + "\n" + items.join("\n") + "\n" + (ordered ? "</ol>" : "</ul>"));
        } else {
            const para = [];
            while (i < lines.length && !isBlank(lines[i]) && !startsBlock(lines[i])) {
                para.push(lines[i++].trim());
            }
            html.push("<p>" + inline(para.join(" ")) + "</p>");
        }
    }
    return html.join("\n");
}

function page(p) {
    const md = fs.readFileSync(path.join(DIR, p.md), "utf8").replace(/\r\n/g, "\n");
    const title = plain((md.match(/^#\s+(.*)$/m) || [null, "Spend n Worth"])[1]);
    const nav = PAGES.map((q) => `<a class="page" href="${q.html}"${q === p ? ' aria-current="page"' : ""}>${q.nav}</a>`).join("\n            ");
    return `<!DOCTYPE html>
<!-- Built from ${p.md} by build-html.js. Edit the Markdown, then run: node docs/build-html.js -->
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="color-scheme" content="dark">
        <title>${esc(title)}</title>
        <link rel="icon" href="images/favicon.png" type="image/png">
        <link rel="stylesheet" href="docs.css">
    </head>
    <body>
        <header class="topbar">
            <nav>
            <a class="brand" href="index.html"><img src="images/logo.png" alt="Spend n Worth" width="173" height="28"></a>
            ${nav}
            </nav>
        </header>
        <main>
${blocks(md.split("\n"), new Set())}
        </main>
        <footer>Built from <a href="${p.md}">${p.md}</a>. The Markdown files are the source of these pages.</footer>
    </body>
</html>
`;
}

for (const p of PAGES) {
    fs.writeFileSync(path.join(DIR, p.html), page(p));
    console.log(`${p.md} -> ${p.html}`);
}
