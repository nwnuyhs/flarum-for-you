import app from 'flarum/forum/app';
import { extend, override } from 'flarum/common/extend';
import DiscussionListState from 'flarum/forum/states/DiscussionListState';

export const SORT = 'forYou';

/** 推荐 is the first tab, and the list shown when none is picked (admin setting) */
function isDefault(): boolean {
  return !!app.forum.attribute('forYouDefault');
}

app.initializers.add('nwnuyhs-for-you', () => {
  // 推荐 in the sort options (not while searching: results stay by relevance)
  extend(DiscussionListState.prototype, 'sortMap', function (this: DiscussionListState, map: Record<string, any>) {
    if (this.params.q) return;

    const option = { sort: SORT, label: app.translator.trans('nwnuyhs-for-you.forum.sort') };

    if (!isDefault()) {
      map[SORT] = option;
      return;
    }

    // the first key is the default: the URL leaves it out, the list asks for it
    const rest = { ...map };
    Object.keys(map).forEach((key) => delete map[key]);
    map[SORT] = option;
    Object.assign(map, rest);
  });

  // no sort in the URL: ask for 推荐 rather than the API's default (latest)
  override(DiscussionListState.prototype, 'getSort', function (this: DiscussionListState, original: () => string) {
    const sort = original();
    return sort || (isDefault() && !this.params.q ? SORT : sort);
  });

  // The page comes with the latest discussions already in it (the server's
  // default list, also what search engines read). For 推荐 that list is not
  // the one asked for: fetch the reader's own instead.
  override(DiscussionListState.prototype, 'loadPage', function (this: DiscussionListState, original: (page?: number) => any, page = 1) {
    if (this.currentSort() === SORT && (app as any).data?.apiDocument) {
      (app as any).data.apiDocument = null;
    }

    return original(page);
  });
});
