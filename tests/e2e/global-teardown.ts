import { createCoverageReport, isCoverageEnabled } from './helpers/coverage';

const globalTeardown = async (): Promise<void> => {
  if (!isCoverageEnabled()) {
    return;
  }

  const mcr = createCoverageReport();

  if (mcr.hasCache()) {
    await mcr.generate();
  }
};

export default globalTeardown;
