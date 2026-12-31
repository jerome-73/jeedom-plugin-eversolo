// Lecteur factice pour la recopie d'écran : WebSocket sur 127.0.0.1:9599, protocole du rapport de capture.
// Usage : NODE_PATH=<dossier avec le module ws> node tests/recopie/lecteur-factice.js [mode] ; mode : normal (défaut), muet (aucune image),
// silencieux (n'annonce rien). Les images viennent de /tmp/evs-rc-test.h264 (ffmpeg, voir tests/recopie/test.js). Journal des messages reçus
// dans /tmp/evs-rc-recus.json (type + charge utile).
const { WebSocketServer } = require('ws')
const fs = require('fs')
const mode = process.argv[2] || 'normal'
const flux = fs.existsSync('/tmp/evs-rc-test.h264') ? fs.readFileSync('/tmp/evs-rc-test.h264') : Buffer.alloc(0)
// Découpe en images : une unité d'accès commence à chaque délimiteur AUD (NAL de type 9)
const images = []
let debut = -1
for (let i = 0; i + 4 < flux.length; i++) {
  if (flux[i] === 0 && flux[i + 1] === 0 && flux[i + 2] === 1 && (flux[i + 3] & 31) === 9) {
    const d = (i > 0 && flux[i - 1] === 0) ? i - 1 : i
    if (debut >= 0) images.push(flux.subarray(debut, d))
    debut = d
  }
}
if (debut >= 0) images.push(flux.subarray(debut))
const recus = []
const ecrire = () => fs.writeFileSync('/tmp/evs-rc-recus.json', JSON.stringify(recus))
ecrire()
const srv = new WebSocketServer({ host: '127.0.0.1', port: 9599, path: '/ws' })
srv.on('connection', (ws) => {
  let minuterie = null
  ws.on('message', (d) => {
    const m = JSON.parse(d.toString())
    recus.push({ type: m.type, payload: m.payload }); ecrire()
    if (m.type === 'connect_device' && mode !== 'silencieux') ws.send(JSON.stringify({ type: 'service_status', ts: Date.now(), payload: {} }))
    if (m.type === 'start_screen' && mode !== 'muet') {
      ws.send(JSON.stringify({ type: 'screen_h264_config', ts: Date.now(), payload: { codec: 'avc1.42C01F', width: 1280, height: 640, touchWidth: 2160, touchHeight: 1080 } }))
      let n = 0, pts = 0n
      minuterie = setInterval(() => {
        if (!images.length) return
        const u = images[n % images.length], cle = (n % images.length) === 0
        const e = Buffer.alloc(21); e.write('WCH2', 0, 'latin1'); e[4] = cle ? 1 : 0; e.writeBigInt64BE(pts, 5); e.writeBigInt64BE(BigInt(Date.now()), 13)
        ws.send(Buffer.concat([e, u])); n++; pts += 33333n
      }, 33)
    }
    if (m.type === 'stop_screen' || m.type === 'disconnect_device') clearInterval(minuterie)
  })
  ws.on('close', () => clearInterval(minuterie))
})
console.log('lecteur factice prêt (' + mode + ', ' + images.length + ' images)')
