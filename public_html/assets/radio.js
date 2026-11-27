/* Онлајн радио од YouTube плејлиста (ID-ата се поставуваат во админ панелот). */
(function () {
  var cfg = window.RADIO || { playlist: [], jingle: '' };
  var list = cfg.playlist.slice().sort(function () { return Math.random() - 0.5; });
  var i = 0, played = 0, player = null, ready = false;
  var now = document.getElementById('now');

  if (!list.length) {
    now.textContent = 'Плејлистата е празна — додади YouTube ID-а во админ панелот.';
  }

  window.onYouTubeIframeAPIReady = function () {
    if (!list.length) return;
    player = new YT.Player('player', {
      height: '0', width: '0', videoId: list[0],
      playerVars: { playsinline: 1 },
      events: {
        onReady: function () { ready = true; },
        onStateChange: function (e) {
          if (e.data === YT.PlayerState.ENDED) window.nextSong();
          if (e.data === YT.PlayerState.PLAYING && player.getVideoData) {
            now.textContent = '♪ ' + (player.getVideoData().title || '');
          }
        }
      }
    });
  };

  window.nextSong = function () {
    if (!ready) return;
    played++;
    if (cfg.jingle && played % 3 === 0) { player.loadVideoById(cfg.jingle); return; }
    i = (i + 1) % list.length;
    player.loadVideoById(list[i]);
  };
  window.playRadio = function () { if (ready) player.playVideo(); };
  window.stopRadio = function () { if (ready) player.stopVideo(); };
})();
