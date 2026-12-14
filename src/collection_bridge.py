import json
import os
import sys
import time
from datetime import datetime
from pathlib import Path
from zoneinfo import ZoneInfo

from anki.collection import SyncOutput
from anki.decks import DEFAULT_DECK_ID
from anki.sync_pb2 import SyncAuth

from collection_store import (
    Rejected, answer_card, card_content, card_mnemonic_status, collection, deck_list, ensure_deck_name_available,
    generate, mark_vocabulary_decks, media_path, metadata, owned_deck, save_deck,
    study, writable_deck,
)
from media_jobs import generate_hint_image
from mnemonic_jobs import claim_mnemonics, finish_mnemonics, mnemonic_backlog, mnemonic_progress


def backup(col, directory, manual=False):
    target = directory / 'backups'
    target.mkdir(mode=0o700, exist_ok=True)
    now = datetime.now(ZoneInfo('Europe/Berlin'))
    day = now.date().isoformat()
    stamp = f'{day}-{now:%H%M%S-%f}-manual' if manual else day
    filename = target / f'{stamp}.colpkg'
    if filename.exists():
        return {'date': day, 'created': False}
    temporary = target / f'.{stamp}.partial'
    try:
        col.export_collection_package(str(temporary), include_media=True, legacy=False)
        temporary.replace(filename)
    finally:
        temporary.unlink(missing_ok=True)
    return {'date': day, 'created': True}


def sync(col, directory, request):
    key = directory / 'anki-sync.key'
    endpoint = request.get('endpoint') or None
    if request.get('password'):
        auth = col.sync_login(request['email'], request['password'], endpoint)
        if not auth.hkey:
            raise Rejected('AnkiWeb hat keinen Synchronisationsschlüssel geliefert.')
        pending = key.with_suffix('.new')
        pending.write_text(auth.hkey, encoding='utf-8')
        pending.replace(key)
        return {'connected': True}
    if not key.is_file():
        return {'configured': False}
    auth = SyncAuth(hkey=key.read_text(encoding='utf-8').strip(), endpoint=endpoint, io_timeout_secs=45)
    only_empty_default = (
        col.card_count() == 0 and col.note_count() == 0
        and all(deck['id'] == 1 and not deck.get('desc') for deck in col.decks.all())
        and not any(Path(col.media.dir()).iterdir())
    )
    result = col.sync_collection(auth, sync_media=True)
    if result.new_endpoint:
        auth.endpoint = result.new_endpoint
    if result.required in {SyncOutput.FULL_SYNC, SyncOutput.FULL_UPLOAD, SyncOutput.FULL_DOWNLOAD}:
        download = result.required == SyncOutput.FULL_DOWNLOAD and only_empty_default
        upload = result.required == SyncOutput.FULL_UPLOAD and request.get('initialUpload', False)
        if not (download or upload):
            raise Rejected('AnkiWeb verlangt einen vollständigen Abgleich. Keine Sammlung wurde überschrieben.', 409)
        col.close_for_full_sync()
        col.full_upload_or_download(auth=auth, server_usn=result.server_media_usn, upload=upload)
        col.reopen(after_full_sync=True)
    deadline = time.monotonic() + 240
    while col.media_sync_status().active:
        if time.monotonic() >= deadline:
            raise Rejected('Der Medienabgleich wurde nicht rechtzeitig fertig. Der nächste Cronlauf setzt ihn fort.', 503)
        time.sleep(0.5)
    return {'synced': True}


def dispatch(directory, request):
    action = request['action']
    if action == 'generate-hint-image':
        return generate_hint_image(directory, request)
    with collection(directory) as col:
        if action == 'backup':
            return backup(col, directory, manual=request.get('manual', False))
        if action == 'sync':
            return sync(col, directory, request)
        if action == 'mark-vocabulary-decks':
            return mark_vocabulary_decks(col)
        if action == 'cron-backlog':
            return mnemonic_backlog(col)
        if action == 'claim-mnemonics':
            return claim_mnemonics(col)
        if action == 'finish-mnemonics':
            return finish_mnemonics(col, request['batch'], request['results'])
        owner = request['owner']
        if action == 'assign':
            deck = col.decks.by_name(request['name'])
            if not writable_deck(col, deck):
                raise Rejected('Nur reguläre Stapel ohne Unterstapel können zugewiesen werden.', 422)
            meta = metadata(deck)
            if meta.get('owner') not in {None, owner}:
                raise Rejected('Der Stapel ist bereits einem anderen Konto zugewiesen.', 409)
            meta['owner'] = owner
            save_deck(col, deck, meta)
            return {'assigned': deck['name']}
        if action == 'list':
            return deck_list(col, owner)
        if action == 'suggestion-context':
            decks = col.decks.all()
            return {
                'titles': [deck['name'] for deck in decks],
                'owned': [
                    {'title': deck['name'], 'focus': meta.get('focus') or ''}
                    for deck in decks if (meta := metadata(deck)).get('owner') == owner
                ],
            }
        if action == 'daily-study':
            decks = [deck for deck in deck_list(col, owner) if deck['due'] > 0]
            remaining = sum(deck['due'] for deck in decks)
            decks.sort(key=lambda deck: deck['id'] != request['deck'])
            for item in decks:
                result = study(col, col.decks.get(item['id']))
                if result['card'] is not None:
                    return result | {'remaining': remaining}
            return {'deck': 0, 'card': None, 'remaining': 0}
        if action == 'check-deck-title':
            return ensure_deck_name_available(col, request['title'])
        if action == 'generate':
            return generate(col, owner, request)
        deck = owned_deck(col, request['deck'], owner)
        if action == 'deck-info':
            return {'name': deck['name'], 'vocabulary': metadata(deck).get('vocabulary')}
        if action in {'deck-cards', 'rename-deck', 'delete-deck'} and '::' in deck['name']:
            raise Rejected('Stapel nicht gefunden.', 404)
        if action == 'deck-cards':
            card_ids = col.db.list('select id from cards where did = ? order by id', deck['id'])
            return {
                'name': deck['name'],
                'cards': [card_content(col.get_card(card_id)) | {'id': card_id} for card_id in card_ids],
                'mnemonicProgress': mnemonic_progress(col, deck),
            }
        if action == 'rename-deck':
            ensure_deck_name_available(col, request['title'], deck['id'])
            if deck['name'] != request['title']:
                col.decks.rename(deck['id'], request['title'])
                deck = col.decks.get(deck['id'], default=False)
            if 'allowReversedReviews' in request:
                meta = metadata(deck)
                if meta.get('allowReversedReviews') is not request['allowReversedReviews']:
                    meta['allowReversedReviews'] = request['allowReversedReviews']
                    deck['bruno'] = meta
                    col.decks.update(deck, preserve_usn=False)
            return None
        if action == 'delete-deck':
            if deck['id'] == DEFAULT_DECK_ID:
                raise Rejected('Der Anki-Standardstapel kann nicht gelöscht werden.', 422)
            col.decks.remove([deck['id']])
            return None
        if action == 'study':
            return study(col, deck, review=request if 'card' in request else None)
        if action == 'answer':
            remaining = answer_card(col, deck, request, count_remaining=request.get('countSubjectRemaining', False))
            if request.get('daily'):
                return {'remaining': sum(item['due'] for item in deck_list(col, owner))}
            return {'remaining': remaining} if remaining is not None else None
        if action == 'delete-card':
            card_id = request['card']
            if col.db.scalar('select did from cards where id = ?', card_id) != deck['id']:
                raise Rejected('Karte nicht gefunden.', 404)
            col.remove_cards_and_orphaned_notes([card_id])
            return None
        if action == 'media-status':
            card_id = request['card']
            if col.db.scalar('select did from cards where id = ?', card_id) != deck['id']:
                raise Rejected('Karte nicht gefunden.', 404)
            anki_card = col.get_card(card_id)
            return {
                'state': card_mnemonic_status(col, deck, anki_card)['mnemonicState'],
                'text': card_content(anki_card)['hint'],
            }
        if action == 'media':
            return media_path(col, deck, request['file'], request.get('card'))
        raise Rejected('Unbekannte Anki-Aktion.', 400)


if __name__ == '__main__':
    os.umask(0o077)
    try:
        result = dispatch(Path(sys.argv[1]), json.load(sys.stdin))
        print(json.dumps({'result': result}, ensure_ascii=False))
    except Rejected as error:
        message, status = error.args if len(error.args) > 1 else (str(error), 400)
        print(json.dumps({'error': message, 'status': status}))
    except Exception as error:
        print(json.dumps({'error': 'Anki konnte die Aktion nicht abschließen.', 'status': 503,
                          'diagnostic': type(error).__name__}))
