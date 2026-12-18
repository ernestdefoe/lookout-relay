import app from 'flarum/admin/app';
import Component from 'flarum/common/Component';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import type Mithril from 'mithril';

interface Job {
  id: string;
  attributes: { op: string; host: string; result: string; createdAt: string };
}

/** What this forum fetched for Lookout: the last 50 jobs, newest first. */
export default class RecentJobs extends Component {
  jobs: Job[] | null = null;

  oninit(vnode: Mithril.Vnode) {
    super.oninit(vnode);
    app
      .request<{ data: Job[] }>({ method: 'GET', url: app.forum.attribute('apiUrl') + '/lookout-relay-jobs' })
      .then((res) => {
        this.jobs = res.data;
        m.redraw();
      })
      .catch(() => {
        this.jobs = []; // an empty list, never an endless spinner
        m.redraw();
      });
  }

  view() {
    return (
      <div className="Form-group LookoutRelay-jobs">
        <label>{app.translator.trans('ernestdefoe-lookout-relay.admin.jobs.title')}</label>
        <p className="helpText">{app.translator.trans('ernestdefoe-lookout-relay.admin.jobs.help')}</p>
        {this.jobs === null ? (
          <LoadingIndicator size="small" display="inline" />
        ) : this.jobs.length === 0 ? (
          <p className="helpText">{app.translator.trans('ernestdefoe-lookout-relay.admin.jobs.none')}</p>
        ) : (
          <table className="LookoutRelay-table">
            <tbody>
              {this.jobs.map((j) => (
                <tr key={j.id}>
                  <td>{new Date(j.attributes.createdAt).toLocaleString()}</td>
                  <td>{j.attributes.op === 'hello' ? app.translator.trans('ernestdefoe-lookout-relay.admin.jobs.hello') : j.attributes.host}</td>
                  <td>{j.attributes.result}</td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </div>
    );
  }
}
