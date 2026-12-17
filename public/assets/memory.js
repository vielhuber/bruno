export default class MemoryTraining {
  static PICTURES = [..."🐸🐳🐝🦊🐢🦋🐧🐙🐞🦉🐬🐘🦀🐌🐰🐼🐵🐶🐱🦁"];
  static PRODUCTS = [
    "🍎 Apfel",
    "🥕 Karotte",
    "🍞 Brot",
    "🥛 Milch",
    "🧀 Käse",
    "🍌 Banane",
    "🍇 Trauben",
    "🍋 Zitrone",
    "🥚 Ei",
    "🍚 Reis",
    "🍅 Tomate",
    "🍯 Honig",
    "🍓 Erdbeere",
    "🥔 Kartoffel",
    "🥦 Brokkoli",
    "🥒 Gurke",
    "🍐 Birne",
    "🥨 Brezel",
  ];

  constructor($root, signal, $music, showRemaining) {
    this.progress = JSON.parse($root.dataset.memory);
    this.showRemaining = showRemaining;
    this.$lobby = $root.querySelector("[data-lobby]");
    this.$goal = $root.querySelector("[data-goal]");
    this.$finished = $root.querySelector("[data-finished]");
    this.$stage = $root.querySelector("[data-stage]");
    this.$games = [...$root.querySelectorAll("[data-game]")];
    this.$next = $root.querySelectorAll("[data-next]");
    this.$title = $root.querySelector("[data-title]");
    this.$level = $root.querySelector("[data-level]");
    this.$score = $root.querySelector("[data-score]");
    this.$clock = $root.querySelector("[data-clock]");
    this.$bar = this.$clock.querySelector("progress");
    this.$time = this.$clock.querySelector("strong");
    this.$prompt = $root.querySelector(".memory-prompt");
    this.$board = $root.querySelector(".memory-board");
    this.$actions = $root.querySelector(".memory-actions");
    this.$abort = $root.querySelector("[data-exit]");
    this.$form = $root.querySelector("form");
    this.$music = $music;
    this.titles = {};
    for (let $game of this.$games) {
      let key = $game.dataset.game;
      this.titles[key] = $game.querySelector("strong").textContent;
      $game.onclick = () => this.start(key);
    }
    for (let $button of this.$next) {
      $button.onclick = () => this.start(this.next);
    }
    $root.querySelector("[data-repeat]").onclick = () => this.start(this.game);
    for (let $exit of $root.querySelectorAll("[data-exit]")) {
      $exit.onclick = () => {
        this.stop();
        if (this.newDay) return window.location.reload();
        this.$stage.hidden = true;
        this.$lobby.hidden = false;
        this.$goal.focus({ preventScroll: true });
        window.scrollTo(0, 0);
      };
    }
    document.addEventListener(
      "keydown",
      (event) => {
        if (
          !this.timer ||
          this.$board.inert ||
          $root.closest("main").inert ||
          event.altKey ||
          event.ctrlKey ||
          event.metaKey ||
          (event.target !== document.body &&
            !this.$stage.contains(event.target)) ||
          (event.key === "Enter" && event.target.closest("button"))
        )
          return;
        let $key = [...this.$board.querySelectorAll("[data-key]")].find(
          ($button) => $button.dataset.key === event.key,
        );
        if (!$key) return;
        event.preventDefault();
        if (!event.repeat) $key.click();
      },
      { signal },
    );
    document.addEventListener(
      "visibilitychange",
      () => {
        this.lastTick = performance.now();
      },
      { signal },
    );
    signal.addEventListener("abort", () => {
      window.clearTimeout(this.midnight);
      this.stop();
    });
    this.overview();
    $root.querySelector("[data-memory-status]").hidden = true;
    this.$lobby.hidden = false;
  }

  overview() {
    let { games, plan, week, remaining } = this.progress;
    window.clearTimeout(this.midnight);
    this.newDay = false;
    this.midnight = window.setTimeout(() => {
      this.newDay = true;
      this.showRemaining();
      if (!this.$lobby.hidden || !this.$actions.hidden)
        window.location.reload();
    }, this.progress.refreshIn * 1000);
    this.next = plan[0];
    this.$goal.textContent = this.showRemaining(remaining);
    this.$lobby.querySelector("[data-plan]").textContent = remaining
      ? `Vorschlag: ${plan.map((game) => this.titles[game]).join(" → ")}`
      : this.$finished.textContent;
    this.$lobby.querySelector("[data-free-play]").hidden = !remaining;
    for (let $button of this.$next) {
      $button.hidden = !this.next;
      $button.textContent = this.next
        ? `${this.titles[this.next]} starten`
        : "";
    }
    let $week = this.$lobby.querySelector(".memory-week");
    let goal = Number($week.dataset.dailyGoal);
    $week.replaceChildren();
    for (let [date, count] of Object.entries(week)) {
      let $day = document.createElement("span");
      $day.title = `${date} · ${count} ${count === 1 ? "Runde" : "Runden"}`;
      $day.textContent = new Date(`${date}T12:00`).toLocaleDateString("de-DE", {
        weekday: "short",
      });
      let $value = document.createElement("b");
      $value.textContent = count >= goal ? "✓" : count || "·";
      if (count >= goal) $day.className = "complete";
      $day.append($value);
      $week.append($day);
    }
    for (let $game of this.$games) {
      let { level, best } = games[$game.dataset.game];
      $game.querySelector(".memory-level").textContent =
        `Stufe ${level}${best ? ` · Rekord ${best}` : ""}`;
    }
  }

  start(game) {
    if (this.newDay) return window.location.reload();
    this.game = game;
    this.level = this.progress.games[game].level;
    this.target = this.progress.games[game].target;
    this.round = crypto.randomUUID();
    this.attempts = 0;
    this.correct = 0;
    this.remaining = 60000;
    this.$lobby.hidden = true;
    this.$stage.hidden = false;
    this.$finished.hidden = true;
    this.$actions.hidden = true;
    this.$abort.hidden = false;
    this.$title.textContent = this.titles[game];
    this.$prompt.className = "memory-prompt";
    this.$title.focus({ preventScroll: true });
    window.scrollTo(0, 0);
    this.$level.textContent = `Stufe ${this.level}`;
    this.$score.textContent =
      game === "pairs" ? "0 Paare · 0 Züge" : "0 richtig";
    this.$clock.hidden = false;
    this.$bar.value = 60;
    this.$time.textContent = "60 s";
    this.$board.dataset.game = game;
    if (game === "tones") {
      window.unlockRatingSound();
      this.$music.muted = true;
    }
    this.lastTick = performance.now();
    this.timer = window.setInterval(() => {
      let now = performance.now();
      let elapsed = now - this.lastTick;
      this.lastTick = now;
      if (document.hidden || this.$stage.closest("main").inert) return;
      this.remaining -= elapsed;
      if (this.remaining <= 0) return this.finish();
      this.$bar.value = this.remaining / 1000;
      this.$time.textContent = `${Math.ceil(this.$bar.value)} s`;
      if (this.pending && this.remaining <= this.pending.at) {
        let { run } = this.pending;
        this.pending = null;
        this.$board.inert = false;
        run();
      }
    }, 50);
    this.question();
  }

  stop() {
    window.clearInterval(this.timer);
    this.timer = null;
    this.pending = null;
    this.$board.inert = false;
    if (this.game === "tones") this.$music.muted = false;
  }

  async finish(feedback = 0) {
    this.stop();
    this.$abort.hidden = true;
    this.$clock.hidden = true;
    if (!this.attempts) {
      this.$board.replaceChildren();
      this.$prompt.className = "memory-prompt";
      this.$prompt.textContent =
        "Zeit abgelaufen. Ohne Antwort zählt die Runde nicht.";
      this.$actions.hidden = false;
      return;
    }
    this.$board.inert = true;
    let saving = window.setTimeout(() => {
      this.$board.replaceChildren();
      this.$prompt.className = "memory-prompt";
      this.$prompt.textContent = "Ergebnis wird gespeichert …";
    }, feedback);
    let body = new FormData(this.$form);
    body.set("game", this.game);
    body.set("round", this.round);
    body.set("level", this.level);
    body.set("correct", this.correct);
    body.set("attempts", this.attempts);
    try {
      let [response] = await Promise.all([
        fetch(this.$form.action, {
          method: "POST",
          headers: { Accept: "application/json" },
          body,
          keepalive: true,
        }),
        new Promise((resolve) => window.setTimeout(resolve, feedback)),
      ]);
      let result = await response.json();
      if (!this.$stage.isConnected) return;
      if ([401, 403, 422].includes(response.status)) {
        this.$prompt.className = "memory-prompt wrong";
        this.$prompt.textContent = result.error;
        delete this.$board.dataset.game;
        this.grid(["Neu laden"], 1, () => window.location.reload());
        return;
      }
      if (!response.ok) throw new Error(result.error);
      this.progress = result;
    } catch {
      delete this.$board.dataset.game;
      this.$prompt.className = "memory-prompt wrong";
      this.$prompt.textContent =
        "Speichern nicht bestätigt. Bitte versuche es erneut.";
      this.grid(["Erneut speichern", "Verwerfen"], 2, (index) => {
        if (index === 0) return this.finish();
        this.$abort.click();
      });
      return;
    } finally {
      window.clearTimeout(saving);
      this.$board.inert = false;
    }
    this.$board.replaceChildren();
    this.$prompt.className = "memory-prompt";
    let completed = this.next && !this.progress.remaining;
    this.overview();
    this.$title.textContent = this.$goal.textContent;
    this.$finished.hidden = Boolean(this.progress.remaining);
    let nextLevel = this.progress.games[this.game].level;
    this.$prompt.textContent = `${this.titles[this.game]} · ${nextLevel > this.level ? "Aufstieg auf Stufe" : "Weiter auf Stufe"} ${nextLevel}`;
    this.$actions.hidden = false;
    this.$actions.querySelector("button:not([hidden])").focus();
    if (completed) window.celebrateReview(4);
  }

  after(milliseconds, run) {
    this.$board.inert = true;
    this.pending = { at: this.remaining - milliseconds, run };
  }

  shuffle(values) {
    let items = [...values];
    for (let index = items.length - 1; index > 0; index--) {
      let other = Math.floor(Math.random() * (index + 1));
      [items[index], items[other]] = [items[other], items[index]];
    }
    return items;
  }

  grid(values, columns, select) {
    let $grid = document.createElement("div");
    $grid.className = "memory-grid";
    $grid.style.setProperty("--columns", columns);
    let $items = values.map((value, index) => {
      let $item = document.createElement(select ? "button" : "span");
      $item.textContent = value;
      if (select) {
        $item.type = "button";
        $item.onclick = () => select(index, $item);
      }
      $grid.append($item);
      return $item;
    });
    this.$board.replaceChildren($grid);
    return $items;
  }

  answer(right, hint, next) {
    this.attempts++;
    if (right) this.correct++;
    let pairs = this.game === "pairs";
    this.$score.textContent = pairs
      ? `${this.correct} ${this.correct === 1 ? "Paar" : "Paare"} · ${this.attempts} ${this.attempts === 1 ? "Zug" : "Züge"}`
      : `${this.correct} / ${this.attempts} richtig`;
    this.$prompt.textContent = right ? "Richtig!" : hint;
    this.$prompt.className = "memory-prompt " + (right ? "right" : "wrong");
    let delay = Math.min(this.remaining, right ? 650 : 1600);
    if ((pairs ? this.correct : this.attempts) === this.target)
      return this.finish(delay);
    this.after(delay, () => {
      this.$prompt.className = "memory-prompt";
      if (next) return next();
      this.question();
    });
  }

  question() {
    switch (this.game) {
      case "numbers":
        return this.askNumber(false);
      case "backwards":
        return this.askNumber(true);
      case "tones":
        return this.playMelody();
      case "pairs":
        return this.findPairs();
      case "missing":
        return this.missingPicture();
      case "tiles":
      case "path":
      case "shopping":
        return this.recallGrid();
      case "faces":
        return this.nameFaces();
      case "nback":
        return this.compareSymbols();
    }
  }

  askNumber(backwards) {
    let level = this.level;
    let $prompt = this.$prompt;
    let $board = this.$board;
    let digits = Array.from({ length: level + (backwards ? 1 : 2) }, () =>
      Math.floor(Math.random() * 10),
    );
    $prompt.textContent = backwards
      ? "Merken und rückwärts eingeben"
      : "Merke dir diese Zahl";
    let $number = document.createElement("strong");
    $number.className = "memory-number";
    $number.textContent = digits.join("");
    $board.replaceChildren($number);
    this.after(1400 + digits.length * 350, () => {
      let solution = (backwards ? digits.reverse() : digits).join("");
      let value = "";
      $prompt.textContent = backwards
        ? "Jetzt rückwärts eingeben"
        : "Welche Zahl war es?";
      $number.textContent = "·".repeat(solution.length);
      let $keys = this.grid(
        [1, 2, 3, 4, 5, 6, 7, 8, 9, "⌫", 0, "OK"],
        3,
        (index, $key) => {
          if (index === 11)
            return this.answer(value === solution, `Lösung: ${solution}`);
          if (index === 9) value = value.slice(0, -1);
          if (index !== 9 && value.length < solution.length)
            value += $key.textContent;
          $number.textContent = value.padEnd(solution.length, "·");
          $keys[11].disabled = value.length !== solution.length;
        },
      );
      for (let $key of $keys) $key.dataset.key = $key.textContent;
      $keys[9].dataset.key = "Backspace";
      $keys[9].setAttribute("aria-label", "Letzte Ziffer löschen");
      $keys[11].dataset.key = "Enter";
      $keys[11].disabled = true;
      $board.prepend($number);
    });
  }

  playMelody() {
    let level = this.level;
    let $prompt = this.$prompt;
    let notes = [262, 294, 330, 392, 440, 523];
    let sequence = Array.from({ length: level + 2 }, () =>
      Math.floor(Math.random() * 6),
    );
    let position = 0;
    $prompt.textContent = "Hör zu und merke dir die Reihenfolge";
    let $keys = this.grid(["C", "D", "E", "G", "A", "C′"], 6, (index) => {
      sound(index);
      if (index !== sequence[position]) {
        this.answer(
          false,
          `Melodie: ${sequence.map((key) => $keys[key].textContent).join(" ")}`,
        );
        return;
      }
      position++;
      if (position === sequence.length) return this.answer(true);
      $prompt.textContent = `Nachspielen · ${position} / ${sequence.length}`;
    });
    let sound = (key) => {
      window.playNotes([notes[key]], "sine", 0, 0.32);
      $keys[key].animate(
        [{ backgroundColor: "white", transform: "translateY(7px)" }, {}],
        340,
      );
    };
    let play = () => {
      if (position === sequence.length) {
        position = 0;
        $prompt.textContent = `Jetzt nachspielen · ${sequence.length} Töne`;
        return;
      }
      sound(sequence[position++]);
      this.after(570 - level * 14, play);
    };
    this.after(500, play);
  }

  findPairs() {
    let $prompt = this.$prompt;
    let pictures = this.shuffle(MemoryTraining.PICTURES).slice(0, this.target);
    let cards = this.shuffle([...pictures, ...pictures]);
    let first = null;
    $prompt.textContent = `Finde ${pictures.length} Paare mit möglichst wenigen Zügen`;
    let $cards = this.grid(
      cards.map(() => "?"),
      cards.length <= 6 ? 3 : 4,
      (index, $card) => {
        $card.textContent = cards[index];
        $card.disabled = true;
        if (first === null) {
          first = index;
          return;
        }
        let match = cards[first] === cards[index];
        if (match) {
          $cards[first].className = "match";
          $card.className = "match";
        }
        this.answer(match, "Kein Paar", () => {
          if (!match) {
            for (let $item of [$card, $cards[first]]) {
              $item.textContent = "?";
              $item.disabled = false;
            }
          }
          first = null;
          $prompt.textContent = `Noch ${pictures.length - this.correct} von ${pictures.length} Paaren`;
        });
      },
    );
  }

  missingPicture() {
    let level = this.level;
    let $prompt = this.$prompt;
    let $board = this.$board;
    let pictures = this.shuffle(MemoryTraining.PICTURES);
    let shown = pictures.slice(0, 3 + level);
    $prompt.textContent = "Merke dir alle Tiere";
    this.grid(shown, Math.min(4, shown.length));
    this.after(2000 + level * 350, () => {
      let [missing, ...rest] = this.shuffle(shown);
      this.grid(rest, Math.min(4, rest.length));
      let $remaining = $board.firstChild;
      let options = this.shuffle([missing, ...pictures.slice(-3)]);
      $prompt.textContent = "Welches Tier fehlt jetzt?";
      this.grid(options, 4, (index) =>
        this.answer(options[index] === missing, `Es fehlt: ${missing}`),
      );
      $board.prepend($remaining);
    });
  }

  recallGrid() {
    let level = this.level;
    let game = this.game;
    let $prompt = this.$prompt;
    let shopping = game === "shopping";
    let path = game === "path";
    let size = 3 + Math.floor(level / 3);
    let count = level + 2;
    let items = shopping
      ? this.shuffle(MemoryTraining.PRODUCTS).slice(0, count + 4)
      : Array.from({ length: size * size }, (_, index) => index);
    let targets = this.shuffle(items).slice(0, count);
    if (path) {
      do {
        targets = [Math.floor(Math.random() * items.length)];
        while (targets.length < count) {
          let last = targets.at(-1);
          let neighbors = items.filter(
            (cell) =>
              !targets.includes(cell) &&
              Math.abs((cell % size) - (last % size)) +
                Math.abs(Math.floor(cell / size) - Math.floor(last / size)) ===
                1,
          );
          if (!neighbors.length) break;
          targets.push(this.shuffle(neighbors)[0]);
        }
      } while (targets.length < count);
    }
    $prompt.textContent = shopping
      ? "Merke dir den Einkaufszettel"
      : path
        ? "Merke dir den Weg ab 1"
        : "Merke dir die hellen Felder";
    let labels = shopping ? targets : items.map(() => "");
    let $preview = this.grid(labels, shopping ? 2 : size);
    if (!shopping) {
      targets.forEach((cell, index) => {
        $preview[cell].className = "lit";
        $preview[cell].textContent = path ? index + 1 : "●";
      });
    }
    this.after(1800 + count * (shopping ? 550 : 280), () => {
      let chosen = [];
      $prompt.textContent = shopping
        ? "Was stand auf dem Zettel?"
        : path
          ? "Folge dem Weg ab 1"
          : "Welche Felder waren hell?";
      $prompt.textContent += ` · ${count}`;
      let $choices = this.grid(
        shopping ? items : labels,
        shopping ? 2 : size,
        (index, $choice) => {
          chosen.push(items[index]);
          $choice.disabled = true;
          $choice.className = "lit";
          if (!shopping) $choice.textContent = path ? chosen.length : "●";
          if (chosen.length < count) return;
          let correct = chosen.every((item, step) =>
            path ? item === targets[step] : targets.includes(item),
          );
          $choices.forEach(($item, position) => {
            let step = targets.indexOf(items[position]);
            $item.className =
              step >= 0 ? "solution" : $item.disabled ? "miss" : "";
            if (path) $item.textContent = step >= 0 ? step + 1 : "";
          });
          this.answer(correct, "So wäre es richtig:");
        },
      );
      if (!shopping)
        $choices.forEach(($cell, index) => {
          $cell.setAttribute("aria-label", `Feld ${index + 1}`);
        });
    });
  }

  nameFaces() {
    let level = this.level;
    let $prompt = this.$prompt;
    let $board = this.$board;
    let count = this.target;
    let names = this.shuffle([
      "Mia",
      "Noah",
      "Alex",
      "Kim",
      "Leo",
      "Sam",
      "Toni",
      "Luca",
      "Eli",
      "Jona",
      "Nika",
      "Max",
    ]).slice(0, count);
    let people = this.shuffle([
      "👩🏽‍🦱",
      "👨🏻‍🦰",
      "👩🏼",
      "👨🏿‍🦱",
      "👩🏻‍🦰",
      "👴🏼",
      "👵🏾",
      "👨🏽‍🦳",
      "🧔🏻",
      "👩🏿",
      "👱🏼‍♂️",
      "👨🏻‍🦲",
    ]).slice(0, count);
    let order = this.shuffle(people);
    $prompt.textContent = "Wer heißt wie?";
    this.grid(
      people.map((person, index) => `${person}\n${names[index]}`),
      count === 4 ? 2 : 3,
    );
    let ask = () => {
      let person = order.pop();
      let name = names[people.indexOf(person)];
      $prompt.textContent = "Wie heißt diese Person?";
      let choices = this.shuffle(names);
      this.grid(choices, 2, (index) =>
        this.answer(choices[index] === name, `Das ist ${name}`, ask),
      );
      let $portrait = document.createElement("div");
      $portrait.className = "memory-portrait";
      $portrait.textContent = person;
      $board.prepend($portrait);
    };
    this.after(1500 + count * 1300 - level * 150, ask);
  }

  compareSymbols() {
    let level = this.level;
    let $prompt = this.$prompt;
    let $board = this.$board;
    let symbols = this.shuffle(MemoryTraining.PICTURES).slice(0, 4 + level);
    let history = [];
    let matches = this.shuffle(
      Array.from({ length: this.target }, (_, index) => index % 2 === 0),
    );
    let show = () => {
      let previous = history.at(-2);
      let same = previous && matches[this.attempts];
      let symbol = same
        ? previous
        : this.shuffle(symbols.filter((item) => item !== previous))[0];
      history.push(symbol);
      let $picture = document.createElement("div");
      $picture.className = "memory-portrait";
      $picture.textContent = symbol;
      if (!previous) {
        $board.replaceChildren($picture);
        $prompt.textContent = `Merken · ${history.length} / 2`;
        this.after(1650, show);
        return;
      }
      $prompt.textContent = `Wie vor zwei Schritten? · ${this.attempts + 1} / ${this.target}`;
      this.grid(["Gleich", "Anders"], 2, (index) =>
        this.answer(
          (index === 0) === same,
          `Vor zwei Schritten: ${previous}`,
          show,
        ),
      );
      $board.prepend($picture);
      if (this.attempts) {
        this.pending = {
          at: this.remaining - (5500 - level * 400),
          run: () =>
            this.answer(
              false,
              `Zu langsam · Vor zwei Schritten: ${previous}`,
              show,
            ),
        };
      }
    };
    show();
  }
}
