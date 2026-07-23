const fs = require("fs");
const path = require("path");
const root = "c:/xampp/htdocs/Bima/Bima";

function walk(d, acc = []) {
  for (const ent of fs.readdirSync(d, { withFileTypes: true })) {
    const p = path.join(d, ent.name);
    if (ent.isDirectory()) {
      if (["vendor", "uploads", "assets", ".git", "scripts"].includes(ent.name)) continue;
      walk(p, acc);
    } else if (ent.name.endsWith(".php")) acc.push(p);
  }
  return acc;
}

let n = 0;
for (const file of walk(root)) {
  const rel = path.relative(root, file).replace(/\\/g, "/");
  if (!rel.includes("/")) continue;
  let src = fs.readFileSync(file, "utf8");
  if (src.includes("assets/css/dashboard.css")) continue;
  if (!/font-awesome/i.test(src)) continue;
  const depth = rel.split("/").length - 1;
  const prefix = "../".repeat(depth);
  const link = `    <link rel="stylesheet" href="${prefix}assets/css/dashboard.css">\n`;
  src = src.replace(/(<link[^>]*font-awesome[^>]*>)/i, link + "$1");
  fs.writeFileSync(file, src);
  n++;
  console.log("styled", rel);
}
console.log("updated", n, "dashboard files");
