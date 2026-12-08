# Chart libraries

Served from kOS itself, so pages load no scripts from other sites. Both are MIT licensed; their
licences are in this folder.

| File | Package | Version | npm integrity (sha512 of the package) |
|---|---|---|---|
| `chart.umd.min.js` | [chart.js](https://www.chartjs.org) | 4.6.3 | `sha512-KbF9XJ3USE/eqhh5yNJh5fNIu/yDtVabYaNk2SueG86wpmN4XPAp+EAiOsTMQWdvnhUEDfvqd3RJuM37cWEKXg==` |
| `chartjs-chart-matrix.min.js` | [chartjs-chart-matrix](https://chartjs-chart-matrix.pages.dev/) (heat maps) | 3.1.0 | `sha512-pdo8DnhFXOisjbLDgfkzZH1w0xmjGqiaAMgkQSHCEMzxQENsXTgkXImIyweDiO7SqlE5PuzjhklyBCiorQhRmw==` |

To update: download the package from the npm registry, check its integrity against the registry's
`dist.integrity`, and copy `dist/chart.umd.min.js` (or `dist/chartjs-chart-matrix.min.js`) here.
The AdminLTE plugin entry `Chartjs` in `config/adminlte.php` loads them, with `public/js/kos-charts.js`.
