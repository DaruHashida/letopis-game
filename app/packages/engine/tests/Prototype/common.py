"""Общее для дампов прототипа: доступ к нему, печать хешей и сборка сезона без наказов."""
import hashlib
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[5] / 'pravila' / 'prototip'))
from dvizhok import Game  # noqa: E402


class Season(Game):
    """Наказы ботов тратят случай, а на этом этапе их ещё нет."""

    def apply_policy(self, b):
        pass


def season(seed, **kw):
    return Season(seed, ['хозяйственник'] * 8, **kw)


def main(dump):
    if len(sys.argv) == 2:
        sys.stdout.write(dump(int(sys.argv[1])))
        return
    for seed in range(int(sys.argv[1]), int(sys.argv[2]) + 1):
        print(seed, hashlib.sha256(dump(seed).encode()).hexdigest())
